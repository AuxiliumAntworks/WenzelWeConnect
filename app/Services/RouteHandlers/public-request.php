<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\TrustedNetworkService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/anfrage'), PHP_URL_PATH) ?: '/anfrage';
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $pdo = Database::pdo();
    wenzel_leads_schema_ensure($pdo);
    wenzel_public_request_schema_ensure($pdo);
    wenzel_customer_request_access_schema_ensure($pdo);
    wenzel_customer_addresses_schema_ensure($pdo);
    $publicRequestPath = $path === '/request' ? '/request' : '/anfrage';
    if (isset($_GET['reset_customer'])) {
        wenzel_customer_request_access_session_clear();
        redirect($publicRequestPath);
    }
    $hasExplicitAccessCode = array_key_exists('customer_access_code', $_POST) || array_key_exists('code', $_GET);
    $explicitAccessCode = trim((string)($_POST['customer_access_code'] ?? $_GET['code'] ?? ''));
    $accessCodeInput = $hasExplicitAccessCode ? $explicitAccessCode : wenzel_customer_request_access_session_code();
    $accessContext = null;
    $accessError = '';
    if ($accessCodeInput !== '') {
        $markAccessUsed = $hasExplicitAccessCode && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
        $accessContext = wenzel_customer_request_access_resolve($pdo, $accessCodeInput, $markAccessUsed);
        if ($accessContext) {
            wenzel_customer_request_access_session_store((string)$accessContext['code']);
        } else {
            wenzel_customer_request_access_session_clear();
            if ($hasExplicitAccessCode) { $accessError = 'Der Kundencode ist ungültig, deaktiviert oder abgelaufen.'; }
            $accessCodeInput = '';
        }
    } elseif ($hasExplicitAccessCode) {
        wenzel_customer_request_access_session_clear();
    }
    $accessCustomerId = (int)($accessContext['customer_id'] ?? 0);
    $accessContacts = is_array($accessContext['contacts'] ?? null) ? $accessContext['contacts'] : [];
    $accessAddresses = is_array($accessContext['addresses'] ?? null) ? $accessContext['addresses'] : [];
    $isOrderAccess = (string)($accessContext['access_type'] ?? 'request') === 'order';
    $orderServiceOptions = wenzel_public_request_service_options();
    $orderPackageOptions = offer_loading_unit_labels();
    $orderAllowedServiceCodes = $isOrderAccess ? wenzel_order_access_allowed_values($accessContext['allowed_service_types'] ?? null,$orderServiceOptions) : array_keys($orderServiceOptions);
    $orderAllowedPackageCodes = $isOrderAccess ? wenzel_order_access_allowed_values($accessContext['allowed_package_types'] ?? null,$orderPackageOptions) : array_keys($orderPackageOptions);
    $orderAllowsDangerousGoods = !$isOrderAccess || (int)($accessContext['allow_dangerous_goods'] ?? 1) === 1;
    $orderDefaultStackable = $isOrderAccess ? wenzel_order_access_stackable_normalize($accessContext['default_stackable'] ?? null) : null;
    $findAccessAddress = static function(array $addresses, int $addressId): ?array {
        foreach ($addresses as $addressRow) { if ((int)($addressRow['id'] ?? -1) === $addressId) { return $addressRow; } }
        return null;
    };
    $orderPickupAddress = $isOrderAccess ? $findAccessAddress($accessAddresses, (int)($accessContext['pickup_address_id'] ?? -1)) : null;
    $orderDeliveryAddress = $isOrderAccess ? $findAccessAddress($accessAddresses, (int)($accessContext['delivery_address_id'] ?? -1)) : null;
    $accessSelectedContactId = (int)($_POST['customer_contact_id'] ?? 0);
    if ($accessContext && $accessSelectedContactId > 0) {
        $validSelected = false;
        foreach ($accessContacts as $accessContactRow) { if ((int)$accessContactRow['id'] === $accessSelectedContactId) { $validSelected = true; break; } }
        if (!$validSelected) { $accessSelectedContactId = 0; }
    }
    if ($accessContext && $accessSelectedContactId < 1 && ((($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') || $isOrderAccess)) {
        foreach ($accessContacts as $accessContactRow) { if (!empty($accessContactRow['is_primary'])) { $accessSelectedContactId = (int)$accessContactRow['id']; break; } }
        if ($accessSelectedContactId < 1 && count($accessContacts) === 1) { $accessSelectedContactId = (int)$accessContacts[0]['id']; }
    }
    $baseUrl = rtrim((string)offer_setting_value('app_base_url','https://weconnect.wenzel-logistics.com'), '/');
    $logoUrl = '/asset/portal-logo';
    $requestLogoHeight = 88;
    $requestLogoHeightMobile = 58;
    try {
        $st = $pdo->query("SELECT setting_key, setting_value FROM design_settings WHERE setting_key IN ('public_request_logo_height','public_request_logo_height_mobile')");
        foreach (($st ? $st->fetchAll() : []) as $r) {
            if (($r['setting_key'] ?? '') === 'public_request_logo_height') { $requestLogoHeight = max(48, min(180, (int)$r['setting_value'])); }
            if (($r['setting_key'] ?? '') === 'public_request_logo_height_mobile') { $requestLogoHeightMobile = max(36, min(120, (int)$r['setting_value'])); }
        }
    } catch (Throwable) {}
    $publicDesign = Layout::settings();
    $validCssColor = static function(mixed $value, string $fallback): string {
        $value = trim((string)$value);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
    };
    $requestPrimary = $validCssColor($publicDesign['color_primary'] ?? '', '#82BC21');
    $requestDark = $validCssColor($publicDesign['color_background_dark'] ?? '', '#111429');
    $requestLight = $validCssColor($publicDesign['color_background_light'] ?? '', '#F5F5F5');
    $requestText = $validCssColor($publicDesign['color_text'] ?? '', '#000000');
    $requestFont = preg_replace('/[^a-zA-Z0-9 _-]/', '', (string)($publicDesign['font_family'] ?? 'Montserrat')) ?: 'Montserrat';
    $renderPublicHead = function(string $title='Transportanfrage') use ($logoUrl, $requestLogoHeight, $requestLogoHeightMobile, $requestPrimary, $requestDark, $requestLight, $requestText, $requestFont) {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><link rel="icon" href="/asset/favicon"><link rel="stylesheet" href="/storage/fonts/montserrat/montserrat-local.css?v=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css?v=1360"><style>:root{--w-primary:'.$requestPrimary.';--w-dark:'.$requestDark.';--w-light:'.$requestLight.';--w-text:'.$requestText.';--w-font:"'.e($requestFont).'",Arial,sans-serif;--w-border:#e4e8ee;--w-muted:#657084;--w-request-logo-height:'.(int)$requestLogoHeight.'px;--w-request-logo-height-mobile:'.(int)$requestLogoHeightMobile.'px}*{box-sizing:border-box}body{margin:0;background:#eef2f6;color:var(--w-dark);font-family:var(--w-font);font-size:15px;min-height:100vh;position:relative;overflow-x:hidden}body:before{content:"";position:absolute;inset:0 0 auto 0;height:660px;background:radial-gradient(circle at 12% 8%,rgba(130,188,33,.36),transparent 280px),radial-gradient(circle at 76% 6%,rgba(130,188,33,.24),transparent 340px),radial-gradient(circle at 48% 42%,rgba(255,255,255,.075),transparent 420px),linear-gradient(142deg,var(--w-dark) 0%,#151936 44%,#080a16 100%);z-index:0;pointer-events:none}body:after{content:"";position:absolute;left:0;right:0;top:520px;height:160px;background:linear-gradient(180deg,rgba(238,242,246,0) 0%,#eef2f6 80%);z-index:0;pointer-events:none}body>*{position:relative;z-index:1}.w-public-top{background:transparent;border-bottom:0;box-shadow:none;position:relative;z-index:5}.w-public-top:after{content:"";position:absolute;left:24px;right:24px;bottom:0;height:1px;background:linear-gradient(90deg,transparent,rgba(255,255,255,.18),transparent)}.w-request-wrap{max-width:1160px;margin:0 auto;padding:0 24px}.w-public-top-inner{min-height:128px;display:flex;align-items:center;justify-content:space-between;gap:24px}.w-request-logo{height:var(--w-request-logo-height)!important;max-height:var(--w-request-logo-height)!important;min-height:var(--w-request-logo-height)!important;width:auto!important;max-width:none!important;object-fit:contain;display:block}.w-top-badge{display:inline-flex;align-items:center;gap:8px;background:rgba(130,188,33,.14);border:1px solid rgba(130,188,33,.42);border-radius:999px;color:#d9f1c4;font-size:.82rem;font-weight:800;padding:7px 12px;white-space:nowrap}.w-request-hero{background:transparent;color:#fff;padding:58px 0 188px;position:relative;overflow:visible}.w-request-hero:before{content:"";position:absolute;right:8%;top:20px;width:360px;height:360px;border-radius:50%;background:radial-gradient(circle,rgba(130,188,33,.22),rgba(130,188,33,0) 68%);filter:blur(2px);pointer-events:none}.w-request-hero:after{content:"";position:absolute;left:50%;bottom:-96px;width:140vw;height:190px;transform:translateX(-50%);background:#eef2f6;border-radius:50% 50% 0 0/100% 100% 0 0;box-shadow:0 -22px 70px rgba(0,0,0,.10)}.w-request-hero-content{position:relative;z-index:1;max-width:820px}.w-kicker{display:inline-flex;align-items:center;gap:9px;color:#d9f1c4;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);border-radius:999px;font-size:.82rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:7px 12px}.w-request-hero h1{font-size:clamp(2.25rem,4.3vw,4rem);line-height:1.03;margin:20px 0 14px;color:#fff;font-weight:800;letter-spacing:-.04em}.w-request-hero p{font-size:1.14rem;line-height:1.65;color:rgba(255,255,255,.78);max-width:780px;margin:0}.w-request-shell{position:relative;z-index:2;margin-top:-124px;padding-bottom:60px;background:transparent}.w-request-card{background:#fff;border-radius:24px;box-shadow:0 22px 55px rgba(17,20,41,.16);border:1px solid rgba(220,226,235,.9);padding:28px}.w-request-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-bottom:24px}.w-request-step{background:#f7f9fb;border:1px solid #e3e8ef;border-radius:14px;padding:11px 12px;font-size:.8rem;font-weight:800;color:#4e596b}.w-request-step span{display:block;color:var(--w-primary);font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px}.w-request-section{border-top:1px solid var(--w-border);padding-top:26px;margin-top:26px}.w-request-section:first-of-type{border-top:0;margin-top:0;padding-top:0}.w-request-section h2{font-size:1.34rem;line-height:1.2;margin:0 0 16px;font-weight:800;color:var(--w-dark)}.w-request-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:16px}.w-col-12{grid-column:span 12}.w-col-8{grid-column:span 8}.w-col-6{grid-column:span 6}.w-col-5{grid-column:span 5}.w-col-4{grid-column:span 4}.w-col-3{grid-column:span 3}.w-request-card label{font-weight:800;font-size:.86rem;color:#273044;margin-bottom:6px;display:block}.w-request-card input,.w-request-card select,.w-request-card textarea{border-radius:14px!important;border-color:#d8dee8!important;background:#fbfcfe!important;min-height:43px}.w-request-card textarea{min-height:auto}.w-request-card input:focus,.w-request-card select:focus,.w-request-card textarea:focus{border-color:var(--w-primary)!important;box-shadow:0 0 0 3px rgba(130,188,33,.16)!important;background:#fff!important}.w-required::after{content:" *";color:#c62828}.w-request-actions{display:flex;justify-content:space-between;gap:16px;align-items:center;flex-wrap:wrap;margin-top:28px;border-top:1px solid var(--w-border);padding-top:22px}.w-request-note{font-size:.86rem;color:var(--w-muted);line-height:1.45}.w-request-submit{background:var(--w-primary)!important;color:var(--w-dark)!important;border:0!important;border-radius:999px!important;font-weight:800!important;padding:0 30px!important;min-height:46px!important;box-shadow:0 12px 28px rgba(130,188,33,.28)}.w-request-success{max-width:860px;margin:-118px auto 70px;background:#fff;border-radius:28px;padding:38px;box-shadow:0 24px 70px rgba(17,20,41,.14);position:relative;z-index:2}.w-request-success-wrap{background:transparent;padding-bottom:1px}.w-request-success h2{font-weight:800}.w-request-ref{font-size:1.2rem;font-weight:800;background:#eef8e5;border:1px solid rgba(130,188,33,.25);border-radius:16px;padding:13px 17px;display:inline-block}.w-hp{position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden}.w-request-card input[type="checkbox"].uk-checkbox{-webkit-appearance:none!important;appearance:none!important;width:25px!important;height:25px!important;min-width:25px!important;min-height:25px!important;margin:0 9px 0 0!important;padding:0!important;vertical-align:middle;border:2px solid #6f7a8d!important;border-radius:7px!important;background-color:#fff!important;background-position:center!important;background-repeat:no-repeat!important;background-size:16px 16px!important;box-shadow:0 1px 2px rgba(17,20,41,.12)!important;cursor:pointer;transition:border-color .15s ease,background-color .15s ease,box-shadow .15s ease,transform .15s ease}.w-request-card input[type="checkbox"].uk-checkbox:hover{border-color:var(--w-primary)!important;box-shadow:0 0 0 4px rgba(130,188,33,.14)!important}.w-request-card input[type="checkbox"].uk-checkbox:focus-visible{outline:3px solid rgba(130,188,33,.34)!important;outline-offset:2px}.w-request-card input[type="checkbox"].uk-checkbox:checked{border-color:#5f9208!important;background-color:var(--w-primary)!important;background-image:url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 20 20%27%3E%3Cpath fill=%27none%27 stroke=%27%23111429%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27 stroke-width=%273.2%27 d=%27M4 10.5l4 4L16 6%27/%3E%3C/svg%3E")!important;box-shadow:0 0 0 4px rgba(130,188,33,.2),0 2px 5px rgba(17,20,41,.16)!important}.w-request-card input[type="checkbox"].uk-checkbox:active{transform:scale(.94)}.w-checkline{display:flex!important;align-items:flex-start;gap:0;font-weight:700!important;color:#273044!important;line-height:1.5;cursor:pointer;padding:5px 0}.w-checkline input{margin-top:0!important;flex:0 0 25px}.w-final-consent{border:1px solid #dce2ea;background:#f8fafc;border-radius:16px;padding:14px 16px}.w-checkbox-option{display:flex!important;align-items:center;gap:0;cursor:pointer;min-height:38px;margin-top:4px!important}@media(max-width:900px){body:before{height:580px}body:after{top:450px}.w-public-top-inner{min-height:88px}.w-request-logo{height:var(--w-request-logo-height-mobile)}.w-top-badge{display:none}.w-request-hero{padding:46px 0 138px}.w-request-card{padding:20px;border-radius:22px}.w-request-steps{grid-template-columns:repeat(2,minmax(0,1fr))}.w-request-grid{display:block}.w-request-grid>div{margin-bottom:14px}.w-request-actions{align-items:stretch}.w-request-submit{width:100%}}@media(max-width:520px){.w-request-wrap{padding:0 16px}.w-request-steps{grid-template-columns:1fr}.w-request-logo{height:var(--w-request-logo-height-mobile)!important;max-height:var(--w-request-logo-height-mobile)!important;min-height:var(--w-request-logo-height-mobile)!important;width:auto!important;max-width:none!important}.w-request-hero h1{font-size:2.05rem}}
.w-request-card{overflow:hidden}.w-request-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:24px}.w-request-card-head h2{margin:0;font-weight:800;color:var(--w-dark)}.w-request-card-head p{margin:6px 0 0;color:var(--w-muted);line-height:1.45}.w-request-progress{height:8px;background:#eef2f6;border-radius:999px;overflow:hidden;margin:0 0 24px}.w-request-progress span{display:block;height:100%;width:25%;background:linear-gradient(90deg,var(--w-primary),#b5df76);border-radius:999px;transition:width .25s ease}.w-request-step{cursor:pointer;transition:all .18s ease}.w-request-step.is-active{background:var(--w-dark);color:#fff;border-color:var(--w-dark);box-shadow:0 10px 24px rgba(17,20,41,.18)}.w-request-step.is-active span{color:#b8ec83}.w-request-step.is-done{background:#eef8e5;border-color:rgba(130,188,33,.35);color:#2d4d17}.w-wizard-page{display:none}.w-wizard-page.is-active{display:block;animation:wFadeIn .18s ease-out}@keyframes wFadeIn{from{opacity:.3;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}.w-page-intro{background:linear-gradient(135deg,#f7fafc,#eef8e5);border:1px solid #e5edf2;border-radius:20px;padding:16px 18px;margin-bottom:20px}.w-page-intro strong{display:block;font-weight:800;color:var(--w-dark);margin-bottom:3px}.w-page-intro span{color:#657084}.w-vat-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:end}.w-vat-btn{border-radius:14px!important;font-weight:800!important;min-height:43px}.w-vat-result{display:none;margin-top:10px;border-radius:16px;padding:12px 14px;font-size:.88rem;line-height:1.45}.w-vat-result.is-ok{display:block;background:#eef8e5;border:1px solid rgba(130,188,33,.35);color:#24450d}.w-vat-result.is-error{display:block;background:#fff2f2;border:1px solid rgba(198,40,40,.18);color:#842020}.w-country-live-wrap{position:relative}.w-country-live-results{display:none;position:absolute;z-index:30;left:0;right:0;top:calc(100% + 6px);background:#fff;border:1px solid #dfe5ed;border-radius:16px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;max-height:260px;overflow:auto}.w-country-live-results.is-open{display:block}.w-country-live-result{display:block;width:100%;border:0;background:transparent;text-align:left;border-radius:11px;padding:9px 10px;font-weight:700;color:#273044;cursor:pointer}.w-country-live-result:hover,.w-country-live-result:focus{background:#f1f6ea;color:var(--w-dark);outline:none}.w-country-live-empty{padding:10px;color:#657084;font-size:.88rem}.w-vat-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}.w-vat-actions button{border-radius:999px!important}.w-wizard-error{display:none;margin-bottom:18px;border-radius:16px}.w-wizard-error.is-visible{display:block}.w-button-secondary{border-radius:999px!important;font-weight:800!important}.w-summary-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.w-summary-box{background:#f7f9fb;border:1px solid #e6ebf0;border-radius:18px;padding:15px}.w-summary-box h3{font-size:1rem;margin:0 0 8px;font-weight:800}.w-summary-box div{color:#4e596b;line-height:1.45;font-size:.92rem}.w-final-consent{background:#fbfcfe;border:1px solid #e6ebf0;border-radius:18px;padding:16px;margin-top:16px}@media(max-width:900px){.w-request-card-head{display:block}.w-summary-grid{grid-template-columns:1fr}.w-vat-row{grid-template-columns:1fr}.w-vat-btn{width:100%}}.w-toast-stack{position:fixed;right:22px;bottom:22px;z-index:12000;width:min(390px,calc(100vw - 32px));display:flex;flex-direction:column;gap:12px;pointer-events:none}.w-toast{--toast-accent:var(--w-primary,var(--w-primary));position:relative;overflow:hidden;display:grid;grid-template-columns:34px minmax(0,1fr) 28px;gap:10px;align-items:start;padding:15px 14px 13px;background:#fff;color:var(--w-dark);border:1px solid rgba(17,20,41,.12);border-radius:12px;box-shadow:0 18px 48px rgba(17,20,41,.24);pointer-events:auto;animation:w-toast-in .26s ease-out both}.w-toast.is-leaving{animation:w-toast-out .22s ease-in both}.w-toast--success{--toast-accent:#3f9b37}.w-toast--danger{--toast-accent:#d94343}.w-toast--warning{--toast-accent:#d69a18}.w-toast--primary{--toast-accent:var(--w-primary,var(--w-primary))}.w-toast__icon{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(130,188,33,.14);color:var(--toast-accent)}.w-toast__content{min-width:0;font-size:13px;line-height:1.45}.w-toast__title{display:block;font-size:14px;font-weight:700;margin-bottom:2px}.w-toast__close{border:0;background:transparent;color:#657080;font-size:24px;line-height:24px;padding:0;cursor:pointer;border-radius:6px}.w-toast__close:hover{background:#f1f3f5;color:var(--w-dark)}.w-toast__progress{position:absolute;left:0;bottom:0;height:4px;width:100%;background:var(--toast-accent);transform-origin:left center;animation:w-toast-progress var(--w-toast-time,5000ms) linear forwards}.w-toast:hover .w-toast__progress{animation-play-state:paused}@keyframes w-toast-in{from{opacity:0;transform:translateY(18px) scale(.97)}to{opacity:1;transform:none}}@keyframes w-toast-out{to{opacity:0;transform:translateY(12px) scale(.98)}}@keyframes w-toast-progress{from{transform:scaleX(1)}to{transform:scaleX(0)}}@media(max-width:640px){.w-toast-stack{left:12px;right:12px;bottom:12px;width:auto}.w-toast{grid-template-columns:30px minmax(0,1fr) 26px;padding:13px 12px}.w-toast__icon{width:28px;height:28px}}</style></head><body class="wc-design-system"><header class="w-public-top"><div class="w-request-wrap"><div class="w-public-top-inner"><a href="/anfrage" aria-label="Wenzel Logistics"><img class="w-request-logo" src="'.$logoUrl.'" alt="Wenzel Logistics"></a><div class="w-top-badge">Anfrage oder Bestellung</div></div></div></header><section class="w-request-hero"><div class="w-request-wrap"><div class="w-request-hero-content"><div class="w-kicker">Wenzel Logistics</div><h1>Transportdaten übermitteln</h1><p>Übermitteln Sie uns die wichtigsten Eckdaten Ihrer Sendung als Anfrage oder direkte Bestellung. Wir prüfen die Angaben und melden uns schnellstmöglich zur weiteren Bearbeitung.</p></div></div></section><main class="w-request-wrap w-request-shell">';
    };
    $renderPublicEnd = function(){ echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/global-toast.js?v=1351"></script><script src="/assets/public-quarter-time.js?v=1"></script></body></html>'; };
    if (isset($_GET['success'])) {
        $successKind = str_starts_with((string)$_GET['success'], 'ORD-') ? 'Bestellung' : 'Anfrage';
        $renderPublicHead($successKind.' erhalten');
        echo '<div class="w-request-success-wrap"><div class="w-request-success"><h2>'.e($successKind).' erfolgreich übermittelt</h2><p>Vielen Dank. Ihre '.e($successKind).' wurde im Wenzel-System erfasst und wird intern geprüft.</p><div class="w-request-ref">Referenz: '.e((string)$_GET['success']).'</div><p class="w-request-note uk-margin-top">Sie erhalten zusätzlich eine Bestätigung per E-Mail.</p><a class="uk-button uk-button-default" href="/anfrage">Neue Anfrage oder Bestellung erfassen</a></div></div><script>try{sessionStorage.removeItem("wenzel.publicRequestWizard.step");}catch(e){}</script>';
        $renderPublicEnd(); exit;
    }
    $errors=[];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $v=function(string $k,string $default=''): string { return trim((string)($_POST[$k] ?? $default)); };
        if ($v('_website') !== '') { http_response_code(400); exit('Ungültige Anfrage.'); }
        $submittedRequestKind = $v('request_kind');
        $requestKind = in_array($submittedRequestKind, ['request', 'order'], true) ? $submittedRequestKind : '';
        $requestKindLabel = $requestKind !== '' ? wenzel_public_request_kind_label($requestKind) : '';
        $timeWindow=function(string $prefix) use ($v): string {
            $from=$v($prefix.'_time_from');
            $to=$v($prefix.'_time_to');
            $details=$v($prefix.'_time_details');
            $range=($from !== '' && $to !== '') ? $from.'-'.$to : ($from !== '' ? 'ab '.$from : ($to !== '' ? 'bis '.$to : ''));
            return trim($range.($range !== '' && $details !== '' ? ' · ' : '').$details);
        };
        $deliveryAvisoType = PublicRequestTransitTimeService::normalizeAvisoType($v('delivery_aviso_type'), !empty($_POST['delivery_aviso_requested']));
        $deliveryDateMode = $isOrderAccess && in_array($v('delivery_date_mode'), ['regular','specific'], true) ? $v('delivery_date_mode') : ($isOrderAccess ? '' : 'specific');
        $data=[
            'request_kind'=>$requestKind,
            'customer_id'=>$accessCustomerId > 0 ? $accessCustomerId : null,
            'customer_contact_id'=>$accessSelectedContactId > 0 ? $accessSelectedContactId : null,
            'company_name'=>$v('company_name'),'contact_name'=>$v('contact_name'),'email'=>$v('email'),'phone'=>$v('phone'),'street'=>$v('street'),'zip'=>$v('zip'),'city'=>$v('city'),'country_code'=>$v('country_code','AT'),'uid_number'=>$v('uid_number'),
            'service_type'=>$v('service_type'),'pickup_company'=>$v('pickup_company'),'pickup_street'=>$v('pickup_street'),'pickup_zip'=>$v('pickup_zip'),'pickup_city'=>$v('pickup_city'),'pickup_country'=>$v('pickup_country','AT'),'pickup_equipment'=>$v('pickup_equipment'),'pickup_date'=>$v('pickup_date')?:null,'pickup_time_window'=>$timeWindow('pickup'),
            'delivery_customer_type'=>in_array($v('delivery_customer_type','company'), ['company','private'], true) ? $v('delivery_customer_type','company') : 'company','delivery_company'=>$v('delivery_company'),'delivery_phone'=>$v('delivery_phone'),'delivery_aviso_requested'=>$deliveryAvisoType !== PublicRequestTransitTimeService::AVISO_NONE ? 1 : 0,'delivery_aviso_type'=>$deliveryAvisoType,'delivery_street'=>$v('delivery_street'),'delivery_zip'=>$v('delivery_zip'),'delivery_city'=>$v('delivery_city'),'delivery_country'=>$v('delivery_country','AT'),'delivery_equipment'=>$v('delivery_equipment'),'delivery_date_mode'=>$deliveryDateMode,'delivery_date'=>$deliveryDateMode === 'regular' ? null : ($v('delivery_date')?:null),'delivery_time_window'=>$timeWindow('delivery'),
            'package_count'=>max(1,(int)($_POST['package_count'] ?? 1)),'package_type'=>$v('package_type'),'weight_kg'=>(float)str_replace(',','.',$v('weight_kg','0')),'stackable'=>$v('stackable'),'dangerous_goods'=>!empty($_POST['dangerous_goods'])?1:0,
            'length_cm'=>$v('length_cm')!==''?(float)str_replace(',','.',$v('length_cm')):null,'width_cm'=>$v('width_cm')!==''?(float)str_replace(',','.',$v('width_cm')):null,'height_cm'=>$v('height_cm')!==''?(float)str_replace(',','.',$v('height_cm')):null,'loading_meter'=>$v('loading_meter')!==''?(float)str_replace(',','.',$v('loading_meter')):null,'volume_m3'=>$v('volume_m3')!==''?(float)str_replace(',','.',$v('volume_m3')):null,'goods_value'=>$v('goods_value')!==''?(float)str_replace(',','.',$v('goods_value')):null,
            'goods_description'=>$v('goods_description'),'frequency'=>$v('frequency'),'target_price'=>$v('target_price'),'current_forwarder'=>$v('current_forwarder'),'notes'=>$v('notes'),'privacy_accepted'=>!empty($_POST['privacy_accepted'])?1:0,'phone_contact_requested'=>$requestKind === 'order' ? 0 : (!empty($_POST['phone_contact_requested'])?1:0),
            'remote_ip'=>(string)($_SERVER['REMOTE_ADDR'] ?? ''),'user_agent'=>substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,255),
        ];
        if ($isOrderAccess) {
            $orderContact = null;
            foreach ($accessContacts as $accessContactRow) { if ((int)($accessContactRow['id'] ?? 0) === $accessSelectedContactId) { $orderContact = $accessContactRow; break; } }
            $orderContactName = $orderContact ? trim((string)($orderContact['title'] ?? '').' '.(string)($orderContact['first_name'] ?? '').' '.(string)($orderContact['last_name'] ?? '')) : '';
            $data = array_replace($data, [
                'request_kind'=>'order',
                'company_name'=>(string)($accessContext['name'] ?? ''),
                'contact_name'=>$orderContactName !== '' ? $orderContactName : (string)($accessContext['name'] ?? 'Kunde'),
                'email'=>(string)(($orderContact['email'] ?? '') ?: ($accessContext['email'] ?? '')),
                'phone'=>(string)(($orderContact['phone'] ?? '') ?: ($orderContact['mobile'] ?? '') ?: ($accessContext['phone'] ?? '')),
                'street'=>(string)($accessContext['street'] ?? ''),
                'zip'=>(string)($accessContext['zip'] ?? ''),
                'city'=>(string)($accessContext['city'] ?? ''),
                'country_code'=>(string)($accessContext['country_code'] ?? 'AT'),
                'uid_number'=>(string)($accessContext['uid_number'] ?? ''),
                'pickup_company'=>(string)($orderPickupAddress['name'] ?? ''),
                'pickup_street'=>(string)($orderPickupAddress['street'] ?? ''),
                'pickup_zip'=>(string)($orderPickupAddress['zip'] ?? ''),
                'pickup_city'=>(string)($orderPickupAddress['city'] ?? ''),
                'pickup_country'=>(string)($orderPickupAddress['country_code'] ?? 'AT'),
                'pickup_equipment'=>wenzel_public_request_equipment_normalize((string)($orderPickupAddress['default_delivery_equipment'] ?? '')),
                'pickup_time_from'=>wenzel_public_request_quarter_time_normalize((string)($orderPickupAddress['default_loading_time_from'] ?? '')),
                'pickup_time_to'=>wenzel_public_request_quarter_time_normalize((string)($orderPickupAddress['default_loading_time_to'] ?? '')),
                'delivery_customer_type'=>'company',
                'delivery_company'=>(string)($orderDeliveryAddress['name'] ?? ''),
                'delivery_street'=>(string)($orderDeliveryAddress['street'] ?? ''),
                'delivery_zip'=>(string)($orderDeliveryAddress['zip'] ?? ''),
                'delivery_city'=>(string)($orderDeliveryAddress['city'] ?? ''),
                'delivery_country'=>(string)($orderDeliveryAddress['country_code'] ?? 'AT'),
                'delivery_equipment'=>wenzel_public_request_equipment_normalize((string)($orderDeliveryAddress['default_delivery_equipment'] ?? '')),
                'delivery_time_from'=>wenzel_public_request_quarter_time_normalize((string)($orderDeliveryAddress['default_loading_time_from'] ?? '')),
                'delivery_time_to'=>wenzel_public_request_quarter_time_normalize((string)($orderDeliveryAddress['default_loading_time_to'] ?? '')),
                'privacy_accepted'=>1,
                'phone_contact_requested'=>0,
            ]);
            $requestKind = 'order';
            $requestKindLabel = wenzel_public_request_kind_label('order');
            $data['loading_meter']=null;
            $data['volume_m3']=null;
            if (!$orderAllowsDangerousGoods) { $data['dangerous_goods']=0; }
        }
        $publicRequestColumns = db_table_columns($pdo, 'public_lead_requests');
        if ($isOrderAccess && (!$orderPickupAddress || !$orderDeliveryAddress)) $errors[]='Der Bestellzugang hat keine gültige Adressvorauswahl. Bitte wenden Sie sich an Wenzel Logistics.';
        if ($isOrderAccess && !in_array((string)$data['service_type'],$orderAllowedServiceCodes,true)) $errors[]='Bitte eine für diese Bestellvorlage freigegebene Leistung auswählen.';
        if ($isOrderAccess && !in_array((string)$data['package_type'],$orderAllowedPackageCodes,true)) $errors[]='Bitte ein für diese Bestellvorlage freigegebenes Lademittel auswählen.';
        if ($requestKind === '') $errors[]='Bitte die Art des Formulars auswählen.';
        $requiredRequestFields=['company_name'=>'Firma','contact_name'=>'Ansprechpartner','service_type'=>'Leistung','pickup_zip'=>'Abhol-PLZ','pickup_city'=>'Abhol-Ort','pickup_country'=>'Abhol-Land','delivery_zip'=>'Liefer-PLZ','delivery_city'=>'Liefer-Ort','delivery_country'=>'Liefer-Land','package_type'=>'Lademittel'];
        if (!$isOrderAccess) { $requiredRequestFields['phone']='Telefon'; }
        foreach($requiredRequestFields as $k=>$label){ if(trim((string)$data[$k])==='') $errors[]=$label.' ist erforderlich.'; }
        if (!in_array((string)$data['stackable'], ['yes','no','unknown'], true)) $errors[]='Bitte angeben, ob das Lademittel stapelbar ist.';
        foreach(['pickup'=>'Abholung','delivery'=>'Lieferung'] as $prefix=>$label){
            foreach (['from'=>'von','to'=>'bis'] as $timePart=>$timeLabel) {
                if ($v($prefix.'_time_'.$timePart)==='') { $errors[]='Zeitfenster '.$timeLabel.' '.$label.' ist erforderlich.'; }
            }
        }
        if(($data['delivery_customer_type'] ?? 'company') === 'private' && trim((string)($data['delivery_phone'] ?? '')) === '') $errors[]='Telefon Empfänger ist bei Privatkunden erforderlich.';
        foreach (PublicRequestTransitTimeService::validate($data['pickup_date'] ?? null, $data['delivery_date'] ?? null, $data['delivery_aviso_type'] ?? null) as $transitError) { $errors[] = $transitError; }
        if(($data['delivery_customer_type'] ?? 'company') === 'private' && ($data['delivery_aviso_type'] ?? PublicRequestTransitTimeService::AVISO_NONE) === PublicRequestTransitTimeService::AVISO_NONE) $errors[]='Aviso ist bei B2C erforderlich.';
        if((!$isOrderAccess || trim((string)$data['email']) !== '') && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[]='Bitte eine gültige E-Mail-Adresse angeben.';
        if($data['weight_kg']<=0) $errors[]='Bitte das Gesamtgewicht angeben.';
        if(!$isOrderAccess && empty($data['privacy_accepted'])) $errors[]='Bitte die Datenschutzzustimmung bestätigen.';
        if(!$isOrderAccess && $requestKind === 'order' && empty($_POST['order_dispatch_confirmation'])) $errors[]='Bitte bestätigen, dass die beauftragte Durchführung erst nach Rückbestätigung durch die Disposition gilt.';
        if($isOrderAccess && empty($data['pickup_date'])) $errors[]='Bitte das Abholdatum angeben.';
        if($isOrderAccess && $deliveryDateMode === '') $errors[]='Bitte Regellaufzeit oder ein spezielles Lieferdatum auswählen.';
        if($isOrderAccess && $deliveryDateMode === 'specific' && empty($data['delivery_date'])) $errors[]='Bitte das spezielle Lieferdatum angeben.';
        if($isOrderAccess && $v('package_count') === '') $errors[]='Bitte die Anzahl der Lademittel angeben.';
        if(!$errors){
            $token=($requestKind === 'order' ? 'ORD-' : 'REQ-').date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
            $pdo->beginTransaction();
            try{
                $insertData = [];
                foreach ($data as $k => $val) { if (isset($publicRequestColumns[$k])) { $insertData[$k] = $val; } }
                $fields=array_keys($insertData); $params=[]; foreach($insertData as $k=>$val){$params[':'.$k]=$val;}
                $params[':token']=$token;
                $pdo->prepare('INSERT INTO public_lead_requests (token,'.implode(',',$fields).',created_at,updated_at) VALUES (:token,:'.implode(',:',$fields).',NOW(),NOW())')->execute($params);
                $requestLookup=$pdo->prepare('SELECT id FROM public_lead_requests WHERE token=:token ORDER BY id DESC LIMIT 1');$requestLookup->execute([':token'=>$token]);$requestId=(int)($requestLookup->fetchColumn() ?: 0);if($requestId<1) throw new RuntimeException('Anfrage-ID konnte nicht ermittelt werden.');
                $customerId=$accessCustomerId > 0 ? $accessCustomerId : wenzel_public_request_inbox_customer_id($pdo);
                $userId=wenzel_public_request_default_user_id($pdo);
                $subject=$requestKindLabel.' über Website – '.$data['company_name'];
                $metadata=json_encode(['public_request_id'=>$requestId,'token'=>$token,'request_kind'=>$requestKind,'service_type'=>$data['service_type'],'customer_email'=>$data['email'],'customer_access_used'=>$accessCustomerId>0,'customer_contact_id'=>$accessSelectedContactId?:null], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                try{$pdo->prepare("INSERT INTO lead_types (code,name,icon,sort_order,is_active,created_at,updated_at) VALUES ('request','Anfrage','file-edit',15,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name), icon=VALUES(icon), is_active=1, updated_at=NOW()")->execute();}catch(Throwable){}
                $leadStatusCode='open';
                if($requestKind==='order'){
                    $statusLookup=$pdo->prepare('SELECT code FROM lead_statuses WHERE LOWER(TRIM(name))=LOWER(:name) ORDER BY is_active DESC,sort_order,id LIMIT 1');
                    $statusLookup->execute([':name'=>'Auftrag erhalten']);
                    $leadStatusCode=trim((string)($statusLookup->fetchColumn()?:''));
                    if($leadStatusCode===''){
                        $pdo->prepare("INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES ('order_received','Auftrag erhalten',27,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),is_active=1,updated_at=NOW()")->execute();
                        $leadStatusCode='order_received';
                    }else{
                        $pdo->prepare('UPDATE lead_statuses SET is_active=1,updated_at=NOW() WHERE code=:code')->execute([':code'=>$leadStatusCode]);
                    }
                }
                $leadParams=[':customer_id'=>$customerId,':customer_contact_id'=>$accessSelectedContactId?:null,':user_id'=>$userId?:1,':created_by'=>$userId?:null,':updated_by'=>$userId?:null,':status_code'=>$leadStatusCode,':subject'=>$subject,':description'=>wenzel_public_request_summary($data),':metadata_json'=>$metadata,':source_reference'=>$token];
                $pdo->prepare('INSERT INTO leads (customer_id,customer_contact_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:customer_contact_id,:user_id,:created_by,:updated_by,"request",:status_code,:subject,:description,"public_request",:source_reference,:metadata_json,NOW(),NOW())')->execute($leadParams);
                $st=$pdo->prepare('SELECT id FROM leads WHERE source=:src AND source_reference=:ref LIMIT 1');$st->execute([':src'=>'public_request',':ref'=>$token]);$leadId=(int)($st->fetchColumn()?:0);
                if($leadId<1) throw new RuntimeException('Lead konnte nicht ermittelt werden.');
                $pdo->prepare('UPDATE public_lead_requests SET lead_id=:lead_id WHERE id=:request_id')->execute([':lead_id'=>$leadId,':request_id'=>$requestId]);
                $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NOW(),NOW())')->execute([':lead_id'=>$leadId,':user_id'=>$userId?:null,':entry_text'=>$requestKindLabel.' über öffentliches Formular eingegangen.']);
                $files=wenzel_public_request_files_store($pdo,$requestId,$leadId,$_FILES['attachments'] ?? null);
                if($files){$pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NOW(),NOW())')->execute([':lead_id'=>$leadId,':user_id'=>$userId?:null,':entry_text'=>'Angehängte Dateien: '.implode(', ',$files)]);}
                $pdo->commit();
            }catch(Throwable $e){$pdo->rollBack();$errors[]='Die Anfrage konnte nicht gespeichert werden. Bitte später erneut versuchen.';error_log('public request failed: '.$e->getMessage());}
            if(!$errors){
                $configuredFromEmail=trim((string)offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com')) ?: 'angebote@wenzel-logistics.com';
                $internalTo=trim((string)offer_setting_value('public_request_internal_to', offer_setting_value('offer_mail_reply_to_email', $configuredFromEmail)));
                $leadUrl=$baseUrl.'/admin/leads/show?id='.(int)($leadId ?? 0);
                $map=['{request.token}'=>$token,'{request.kind}'=>$requestKindLabel,'{lead.url}'=>$leadUrl,'{customer.name}'=>$data['company_name'],'{customer.contact_name}'=>$data['contact_name'],'{customer.email}'=>$data['email'],'{customer.phone}'=>$data['phone'],'{request.service}'=>wenzel_public_request_service_label($data['service_type'])];
                $archiveBcc=trim((string)offer_setting_value('offer_mail_archive_bcc',''));
                if($internalTo!==''){
                    $sub=strtr((string)offer_setting_value('public_request_internal_subject','Neue {request.kind}: {customer.name}'),$map);
                    $body=wenzel_public_request_internal_mail_html($data,$token,$leadUrl);
                    wenzel_public_request_send_notification_mail($pdo, (int)($leadId ?? 0), 'internal', $internalTo, $sub, $body, $archiveBcc, (string)$data['email']);
                } else {
                    error_log('public request internal mail skipped for lead '.(int)($leadId ?? 0).': internal recipient is empty');
                }
                if (filter_var((string)$data['email'], FILTER_VALIDATE_EMAIL)) {
                    $custSub=strtr((string)offer_setting_value('public_request_customer_subject','Ihre {request.kind} bei Wenzel Logistics – {request.token}'),$map);
                    $custBody=wenzel_public_request_customer_mail_html($data,$token);
                    wenzel_public_request_send_notification_mail($pdo, (int)($leadId ?? 0), 'customer', (string)$data['email'], $custSub, $custBody, $archiveBcc);
                }
                redirect('/anfrage?success='.rawurlencode($token));
            }
        }
    }
    $accessPrefill = [];
    if ($accessContext) {
        $accessPrefill = [
            'customer_access_code'=>(string)$accessContext['code'],
            'customer_contact_id'=>$accessSelectedContactId,
            'company_name'=>(string)($accessContext['name'] ?? ''),
            'uid_number'=>(string)($accessContext['uid_number'] ?? ''),
            'street'=>(string)($accessContext['street'] ?? ''),
            'zip'=>(string)($accessContext['zip'] ?? ''),
            'city'=>(string)($accessContext['city'] ?? ''),
            'country_code'=>(string)($accessContext['country_code'] ?? 'AT'),
            'phone'=>(string)($accessContext['phone'] ?? ''),
            'email'=>(string)($accessContext['email'] ?? ''),
            'delivery_equipment'=>wenzel_public_request_equipment_normalize((string)($accessContext['default_delivery_equipment'] ?? '')),
        ];
        if ($isOrderAccess && $orderPickupAddress && $orderDeliveryAddress) {
            $accessPrefill = array_replace($accessPrefill, [
                'request_kind'=>'order',
                'pickup_company'=>(string)($orderPickupAddress['name'] ?? ''),
                'pickup_street'=>(string)($orderPickupAddress['street'] ?? ''),
                'pickup_zip'=>(string)($orderPickupAddress['zip'] ?? ''),
                'pickup_city'=>(string)($orderPickupAddress['city'] ?? ''),
                'pickup_country'=>(string)($orderPickupAddress['country_code'] ?? 'AT'),
                'pickup_time_from'=>wenzel_public_request_quarter_time_normalize((string)($orderPickupAddress['default_loading_time_from'] ?? '')),
                'pickup_time_to'=>wenzel_public_request_quarter_time_normalize((string)($orderPickupAddress['default_loading_time_to'] ?? '')),
                'delivery_company'=>(string)($orderDeliveryAddress['name'] ?? ''),
                'delivery_street'=>(string)($orderDeliveryAddress['street'] ?? ''),
                'delivery_zip'=>(string)($orderDeliveryAddress['zip'] ?? ''),
                'delivery_city'=>(string)($orderDeliveryAddress['city'] ?? ''),
                'delivery_country'=>(string)($orderDeliveryAddress['country_code'] ?? 'AT'),
                'delivery_time_from'=>wenzel_public_request_quarter_time_normalize((string)($orderDeliveryAddress['default_loading_time_from'] ?? '')),
                'delivery_time_to'=>wenzel_public_request_quarter_time_normalize((string)($orderDeliveryAddress['default_loading_time_to'] ?? '')),
            ]);
        }
        foreach ($accessContacts as $accessContactRow) {
            if ((int)$accessContactRow['id'] !== $accessSelectedContactId) { continue; }
            $accessPrefill['contact_name'] = trim((string)($accessContactRow['title'] ?? '').' '.(string)($accessContactRow['first_name'] ?? '').' '.(string)($accessContactRow['last_name'] ?? ''));
            $accessPrefill['email'] = (string)($accessContactRow['email'] ?? $accessPrefill['email']);
            $accessPrefill['phone'] = (string)(($accessContactRow['phone'] ?? '') ?: ($accessContactRow['mobile'] ?? $accessPrefill['phone']));
            break;
        }
    }
    $old=array_merge(['request_kind'=>'','delivery_customer_type'=>'company','delivery_date_mode'=>''], $accessPrefill, $_POST ?? []);
    $splitTimeWindow=function(string $prefix) use (&$old): void {
        if (($old[$prefix.'_time_from'] ?? '') !== '' || ($old[$prefix.'_time_to'] ?? '') !== '' || ($old[$prefix.'_time_details'] ?? '') !== '' || trim((string)($old[$prefix.'_time_window'] ?? '')) === '') { return; }
        $window=trim((string)$old[$prefix.'_time_window']);
        $parts=preg_split('/\s*·\s*/u', $window, 2);
        $range=trim((string)($parts[0] ?? ''));
        $old[$prefix.'_time_details']=trim((string)($parts[1] ?? ''));
        if (preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $range, $m)) { $old[$prefix.'_time_from']=$m[1]; $old[$prefix.'_time_to']=$m[2]; return; }
        if (preg_match('/^ab\s+(\d{1,2}:\d{2})$/i', $range, $m)) { $old[$prefix.'_time_from']=$m[1]; return; }
        if (preg_match('/^bis\s+(\d{1,2}:\d{2})$/i', $range, $m)) { $old[$prefix.'_time_to']=$m[1]; return; }
        $old[$prefix.'_time_details']=trim($window);
    };
    $splitTimeWindow('pickup');
    $splitTimeWindow('delivery');
    $publicPackageTypes = [];
    try {
        if (db_table_exists($pdo, 'freight_pallet_types')) {
            $packageTypeStmt = $pdo->query('SELECT code,name,length_cm,width_cm FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name,code');
            $publicPackageTypes = $packageTypeStmt ? ($packageTypeStmt->fetchAll() ?: []) : [];
        }
    } catch (Throwable) { $publicPackageTypes = []; }
    if (!$publicPackageTypes) {
        $publicPackageTypes = [
            ['code'=>'euro_pallet','name'=>'Europalette 120 × 80 cm','length_cm'=>120,'width_cm'=>80],
            ['code'=>'one_way_pallet','name'=>'Einwegpalette','length_cm'=>null,'width_cm'=>null],
            ['code'=>'half_pallet','name'=>'Eurohalbpalette 80 × 60 cm','length_cm'=>80,'width_cm'=>60],
            ['code'=>'box_pallet','name'=>'Gitterbox','length_cm'=>null,'width_cm'=>null],
            ['code'=>'carton','name'=>'Karton / Paket','length_cm'=>null,'width_cm'=>null],
            ['code'=>'custom','name'=>'Sondermaß','length_cm'=>null,'width_cm'=>null],
        ];
    }
    if ($isOrderAccess) {
        $publicPackageTypes=array_values(array_filter($publicPackageTypes,static fn(array $row): bool => in_array((string)($row['code'] ?? ''),$orderAllowedPackageCodes,true)));
        if (!$publicPackageTypes) {
            foreach ($orderAllowedPackageCodes as $packageCode) { if (isset($orderPackageOptions[$packageCode])) { $publicPackageTypes[]=['code'=>$packageCode,'name'=>$orderPackageOptions[$packageCode],'length_cm'=>null,'width_cm'=>null]; } }
        }
        $orderServiceOptions=array_intersect_key($orderServiceOptions,array_flip($orderAllowedServiceCodes));
    }
    $field=function(string $name,string $label,bool $required=false,string $type='text',string $class='w-col-6', string $extra='') use ($old){ $val=e((string)($old[$name]??'')); echo '<div class="'.$class.'"><label'.($required?' class="w-required"':'').' for="req_'.e($name).'">'.e($label).'</label><input class="uk-input" id="req_'.e($name).'" type="'.e($type).'" name="'.e($name).'" value="'.$val.'"'.($required?' data-required="1"':'').' '.$extra.'></div>'; };
    $select=function(string $name,string $label,array $opts,bool $required=false,string $class='w-col-6') use ($old){ echo '<div class="'.$class.'"><label'.($required?' class="w-required"':'').' for="req_'.e($name).'">'.e($label).'</label><select class="uk-select" id="req_'.e($name).'" name="'.e($name).'"'.($required?' data-required="1"':'').'>'; foreach($opts as $k=>$v){echo '<option value="'.e($k).'"'.selected((string)($old[$name]??''),(string)$k).'>'.e($v).'</option>'; } echo '</select></div>'; };
    $quarterTimeControlHtml=static function(string $name,string $id,string $label,string $current,bool $required=true): string {
        $hour=''; $minute='00';
        if (preg_match('/^(?:[01]\\d|2[0-3]):(?:00|15|30|45)$/', $current)) { [$hour,$minute]=explode(':',$current,2); }
        $html='<div class="w-quarter-time" data-quarter-time><input class="w-quarter-time__hour" id="'.e($id).'" type="number" min="0" max="23" step="1" value="'.e($hour).'" placeholder="HH" aria-label="'.e($label).' – Stunde"'.($required?' required':'').'><span class="w-quarter-time__separator" aria-hidden="true">:</span><input class="w-quarter-time__minute" type="text" value="'.e($minute).'" readonly role="spinbutton" aria-valuemin="0" aria-valuemax="45" aria-valuenow="'.(int)$minute.'" aria-label="'.e($label).' – Minuten" data-quarter-minute-input><span class="w-quarter-time__controls"><button type="button" data-quarter-direction="1" aria-label="Minuten um 15 erhöhen">▲</button><button type="button" data-quarter-direction="-1" aria-label="Minuten um 15 verringern">▼</button></span>';
        return $html.'<input type="hidden" name="'.e($name).'" value="'.e($current).'" data-quarter-time-value'.($required?' data-required="1" data-label="'.e($label).'"':'').'></div>';
    };
    $quarterTimeField=static function(string $name,string $label,string $class='w-col-4') use ($old,$quarterTimeControlHtml): void {
        echo '<div class="'.e($class).'"><label class="w-required" for="req_'.e($name).'">'.e($label).'</label>'.$quarterTimeControlHtml($name,'req_'.$name,$label,(string)($old[$name]??''),true).'</div>';
    };
    $quarterTimeStyles='<style>.w-quarter-time{display:grid;grid-template-columns:minmax(58px,1fr) auto minmax(58px,1fr) 28px;align-items:stretch;min-height:43px;border:1px solid #d8dee8;border-radius:13px;background:#fbfcfe;overflow:hidden;transition:border-color .15s ease,box-shadow .15s ease}.w-quarter-time:focus-within{border-color:var(--w-primary);box-shadow:0 0 0 3px rgba(130,188,33,.16);background:#fff}.w-quarter-time .w-quarter-time__hour,.w-quarter-time .w-quarter-time__minute{width:100%!important;min-width:0!important;height:41px!important;min-height:41px!important;margin:0!important;padding:0 8px!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;text-align:center;font:inherit;font-weight:800;color:#273044}.w-quarter-time__minute{cursor:default}.w-quarter-time__separator{display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:900;color:#657084}.w-quarter-time__controls{display:grid;grid-template-rows:1fr 1fr;border-left:1px solid #d8dee8}.w-quarter-time__controls button{display:flex;align-items:center;justify-content:center;width:28px;min-height:20px;padding:0;border:0;background:#f0f4f7;color:#4e596b;font-size:.58rem;line-height:1;cursor:pointer}.w-quarter-time__controls button+button{border-top:1px solid #d8dee8}.w-quarter-time__controls button:hover,.w-quarter-time__controls button:focus{background:var(--w-primary);color:var(--w-dark);outline:0}.w-quarter-time input[type="hidden"]{display:none!important}</style>';
    $countryOptions = country_options(true);
    $countryLabel = function(string $code) use ($countryOptions): string { $code=strtoupper(trim($code)); return $code!=='' ? (string)($countryOptions[$code] ?? $code) : ''; };
    $countryLive=function(string $name,string $label,bool $required=false,string $class='w-col-3') use ($old,$countryLabel){
        $code=strtoupper(trim((string)($old[$name]??'')));
        $display=$countryLabel($code);
        echo '<div class="'.$class.' w-country-live-wrap"><label'.($required?' class="w-required"':'').' for="req_'.e($name).'_search">'.e($label).'</label>';
        echo '<input class="uk-input w-country-live-input" id="req_'.e($name).'_search" type="search" value="'.e($display).'" placeholder="Land suchen …" autocomplete="off" data-country-for="req_'.e($name).'">';
        echo '<input type="hidden" id="req_'.e($name).'" name="'.e($name).'" value="'.e($code).'"'.($required?' data-required="1" data-label="'.e($label).'"':'').'>';
        echo '<div class="w-country-live-results" data-country-results="req_'.e($name).'"></div></div>';
    };
    if ($isOrderAccess) {
        $renderPublicHead('Bestellung erfassen');
        $orderAddressText = static function(?array $address): string {
            if (!$address) { return 'Keine gültige Adresse eingestellt'; }
            return implode("\n", array_values(array_filter([
                trim((string)($address['name'] ?? '')),
                trim((string)($address['street'] ?? '')),
                trim((string)($address['zip'] ?? '').' '.(string)($address['city'] ?? '')),
                strtoupper(trim((string)($address['country_code'] ?? ''))),
            ], static fn(string $line): bool => $line !== '')));
        };
        $pickupEquipmentLabel = wenzel_public_request_equipment_label((string)($orderPickupAddress['default_delivery_equipment'] ?? ''));
        $deliveryEquipmentLabel = wenzel_public_request_equipment_label((string)($orderDeliveryAddress['default_delivery_equipment'] ?? ''));
        $pickupLoadingSchedule = json_encode(wenzel_loading_schedule_normalize((string)($orderPickupAddress['default_loading_schedule_json'] ?? ''),(string)($orderPickupAddress['default_loading_time_from'] ?? ''),(string)($orderPickupAddress['default_loading_time_to'] ?? '')), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '{}';
        $deliveryLoadingSchedule = json_encode(wenzel_loading_schedule_normalize((string)($orderDeliveryAddress['default_loading_schedule_json'] ?? ''),(string)($orderDeliveryAddress['default_loading_time_from'] ?? ''),(string)($orderDeliveryAddress['default_loading_time_to'] ?? '')), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '{}';
        $orderTimeValue = static function(mixed $value): string {
            return wenzel_public_request_quarter_time_normalize((string)$value) ?: '00:00';
        };
        $orderInitialStep = $errors && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 2 : 1;
        echo '<style>.w-order-access-card{width:100%;max-width:1160px;margin:0 auto;background:#fff;border:1px solid #dce3eb;border-radius:26px;padding:30px;box-shadow:0 24px 64px rgba(17,20,41,.16)}.w-order-access-head h2{margin:0;font-weight:800}.w-order-access-head p{color:#657084;margin:7px 0 0}.w-order-steps{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:22px 0}.w-order-step{border:1px solid #dfe5ed;border-radius:14px;background:#f7f9fb;padding:11px 14px;text-align:left;font-weight:800;color:#536073}.w-order-step span{display:block;font-size:.7rem;text-transform:uppercase;color:var(--w-primary)}.w-order-step.is-active{background:var(--w-dark);color:#fff;border-color:var(--w-dark)}.w-order-page{display:none}.w-order-page.is-active{display:block}.w-order-route{display:grid;grid-template-columns:1fr 54px 1fr;gap:14px;align-items:stretch;margin:18px 0 24px}.w-order-address{background:#f7f9fb;border:1px solid #e1e7ee;border-radius:18px;padding:17px}.w-order-address span{display:block;color:#657084;font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;margin-bottom:7px}.w-order-address strong{display:block;white-space:pre-line;line-height:1.5}.w-order-equipment{margin-top:10px;padding-top:9px;border-top:1px solid #dfe5ed;color:#355d13;font-size:.84rem;font-weight:800}.w-order-route-arrow{display:flex;align-items:center;justify-content:center;color:var(--w-primary);font-size:28px}.w-order-date-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.w-order-date-box,.w-order-detail-box{border:1px solid #e1e7ee;border-radius:18px;padding:18px}.w-order-date-box h3,.w-order-detail-box h3{margin:0 0 14px;font-size:1rem;font-weight:800}.w-order-time-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.w-order-detail-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:14px}.w-order-col-12{grid-column:span 12}.w-order-col-6{grid-column:span 6}.w-order-col-4{grid-column:span 4}.w-order-col-3{grid-column:span 3}.w-order-access-card label{display:block;font-size:.84rem;font-weight:800;margin:0 0 6px}.w-order-access-card input,.w-order-access-card select,.w-order-access-card textarea{width:100%;border-radius:13px!important;background:#fbfcfe!important}.w-order-dimensions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.w-order-actions{display:flex;align-items:center;justify-content:space-between;gap:16px;border-top:1px solid #e1e7ee;margin-top:24px;padding-top:20px}.w-order-actions p{margin:0;color:#657084;font-size:.84rem;line-height:1.45}.w-order-errors{background:#fff1f1;border:1px solid rgba(198,40,40,.3);border-radius:16px;padding:14px 18px;color:#8f1d1d;margin:0 0 18px}.w-order-errors ul{margin:6px 0 0}.w-order-config-error{background:#fff6e5;border:1px solid #e9b949;border-radius:16px;padding:14px 18px;color:#704b00;margin:18px 0}@media(max-width:760px){.w-order-access-card{width:100%;max-width:100%;padding:20px}.w-order-route,.w-order-date-grid{grid-template-columns:1fr}.w-order-route-arrow{transform:rotate(90deg)}.w-order-detail-grid{display:block}.w-order-detail-grid>div{margin-bottom:14px}.w-order-actions{display:block}.w-order-actions .uk-button{width:100%;margin-top:12px}}@media(max-width:480px){.w-order-steps,.w-order-time-grid,.w-order-dimensions{grid-template-columns:1fr}}</style>';
        echo '<style>.w-order-steps,.w-order-date-grid{column-gap:82px}.w-order-access-card .wc-switch{display:inline-flex;margin-top:24px}.w-order-access-card .wc-switch__control{width:3rem!important;min-width:3rem!important;height:1.75rem!important;min-height:1.75rem!important;padding:0!important;border-radius:999px!important;background:var(--wc-color-neutral-surface)!important}.w-order-access-card .wc-switch__control:checked{background:var(--wc-color-primary)!important}.w-order-confirmation-note{display:flex;align-items:flex-start;gap:11px;margin-top:18px;padding:14px 16px;border:1px solid #f1cc86;border-left:4px solid var(--wc-color-warning);border-radius:14px;background:var(--wc-color-warning-surface);color:#704400;font-size:.88rem;font-weight:700;line-height:1.5}.w-order-confirmation-note:before{content:"i";display:inline-flex;align-items:center;justify-content:center;flex:0 0 22px;width:22px;height:22px;border-radius:50%;background:var(--wc-action-review);color:var(--wc-action-on-review);font-size:.78rem;font-weight:900}.w-order-actions>.w-request-submit{margin-left:auto}.w-order-window-options{margin-top:12px;padding:11px 12px;border:1px solid #dfe5ed;border-radius:13px;background:#f7f9fb}.w-order-window-options[hidden]{display:none}.w-order-window-options__label{display:block;margin-bottom:8px;color:#657084;font-size:.76rem;font-weight:800}.w-order-window-options__buttons{display:flex;flex-wrap:wrap;gap:8px}.w-order-window-option{border:1px solid rgba(130,188,33,.55);border-radius:999px;background:#fff;padding:7px 11px;color:#2e5114;font-size:.82rem;font-weight:800;cursor:pointer}.w-order-window-option:hover,.w-order-window-option:focus{background:var(--w-primary);color:var(--w-dark);outline:0}</style>';
        echo '<form method="post" class="w-order-access-card" id="publicOrderTemplate" data-initial-step="'.$orderInitialStep.'">'.csrf_field().'<input class="w-hp" name="_website" tabindex="-1" autocomplete="off"><input type="hidden" name="customer_access_code" value="'.e((string)($accessContext['code'] ?? '')).'"><input type="hidden" name="customer_contact_id" value="'.(int)$accessSelectedContactId.'"><div class="w-order-access-head"><div class="w-kicker" style="color:#426d12;background:#eef8e5;border-color:rgba(130,188,33,.3)">Bestellvorlage</div><h2 class="uk-margin-small-top">Transport bestellen</h2><p>Absender, Empfänger und deren Ausstattung sind fest hinterlegt. Termine und Sendungsdetails erfassen Sie in zwei Schritten.</p></div><div class="w-order-steps"><button class="w-order-step" type="button" data-order-step="1"><span>Schritt 1</span>Termine</button><button class="w-order-step" type="button" data-order-step="2"><span>Schritt 2</span>Lieferdetails</button></div>';
        if ($errors) { echo '<div class="w-order-errors"><strong>Bitte prüfen:</strong><ul>'; foreach ($errors as $error) { echo '<li>'.e($error).'</li>'; } echo '</ul></div>'; }
        if (!$orderPickupAddress || !$orderDeliveryAddress) { echo '<div class="w-order-config-error"><strong>Bestellzugang unvollständig.</strong><br>Die Adressvorauswahl muss von Wenzel Logistics korrigiert werden.</div>'; }
        echo '<section class="w-order-page" data-order-page="1"><div class="w-order-route"><div class="w-order-address"><span>Absender</span><strong>'.e($orderAddressText($orderPickupAddress)).'</strong>'.($pickupEquipmentLabel !== '' ? '<div class="w-order-equipment">Ausstattung: '.e($pickupEquipmentLabel).'</div>' : '').'</div><div class="w-order-route-arrow" aria-hidden="true">→</div><div class="w-order-address"><span>Empfänger</span><strong>'.e($orderAddressText($orderDeliveryAddress)).'</strong>'.($deliveryEquipmentLabel !== '' ? '<div class="w-order-equipment">Ausstattung: '.e($deliveryEquipmentLabel).'</div>' : '').'</div></div>';
        echo '<div class="w-order-date-grid"><section class="w-order-date-box"><h3>Abholung</h3><label for="orderPickupDate">Abholdatum *</label><input class="uk-input" id="orderPickupDate" type="date" name="pickup_date" value="'.e((string)($old['pickup_date'] ?? '')).'" required><div class="w-order-time-grid uk-margin-small-top"><div><label for="orderPickupFrom">Zeitfenster von *</label><input class="uk-input" id="orderPickupFrom" type="time" name="pickup_time_from" value="'.e($orderTimeValue($old['pickup_time_from'] ?? '')).'" required></div><div><label for="orderPickupTo">Zeitfenster bis *</label><input class="uk-input" id="orderPickupTo" type="time" name="pickup_time_to" value="'.e($orderTimeValue($old['pickup_time_to'] ?? '')).'" required></div></div><div class="w-order-window-options" data-order-window-options data-date="orderPickupDate" data-from="orderPickupFrom" data-to="orderPickupTo" data-schedule="'.e($pickupLoadingSchedule).'" hidden></div></section><section class="w-order-date-box"><h3>Lieferung</h3><label for="orderDeliveryDateMode">Lieferdatum *</label><select class="uk-select" id="orderDeliveryDateMode" name="delivery_date_mode" required><option value="">Bitte wählen</option><option value="regular"'.selected((string)($old['delivery_date_mode'] ?? ''),'regular').'>Regellaufzeit</option><option value="specific"'.selected((string)($old['delivery_date_mode'] ?? ''),'specific').'>Spezielles Lieferdatum</option></select><div id="orderSpecificDeliveryDate" class="uk-margin-small-top"'.((string)($old['delivery_date_mode'] ?? '') === 'specific' ? '' : ' hidden').'><label for="orderDeliveryDate">Spezielles Lieferdatum *</label><input class="uk-input" id="orderDeliveryDate" type="date" name="delivery_date" value="'.e((string)($old['delivery_date'] ?? '')).'"'.((string)($old['delivery_date_mode'] ?? '') === 'specific' ? ' required' : '').'></div><div class="w-order-time-grid uk-margin-small-top"><div><label for="orderDeliveryFrom">Zeitfenster von *</label><input class="uk-input" id="orderDeliveryFrom" type="time" name="delivery_time_from" value="'.e($orderTimeValue($old['delivery_time_from'] ?? '')).'" required></div><div><label for="orderDeliveryTo">Zeitfenster bis *</label><input class="uk-input" id="orderDeliveryTo" type="time" name="delivery_time_to" value="'.e($orderTimeValue($old['delivery_time_to'] ?? '')).'" required></div></div><div class="w-order-window-options" data-order-window-options data-date="orderDeliveryDate" data-from="orderDeliveryFrom" data-to="orderDeliveryTo" data-schedule="'.e($deliveryLoadingSchedule).'" hidden></div></section></div><div class="w-order-actions"><p>Im nächsten Schritt ergänzen Sie die Sendungsdaten.</p><button class="uk-button w-request-submit" type="button" id="orderTemplateNext">Weiter zu den Lieferdetails</button></div></section>';
        echo '<section class="w-order-page" data-order-page="2"><div class="w-order-detail-box"><h3>Sendungs- und Lieferdetails</h3><div class="w-order-detail-grid"><div class="w-order-col-6"><label for="orderServiceType">Leistung *</label><select class="uk-select" id="orderServiceType" name="service_type" required><option value="">Bitte wählen</option>';
        foreach ($orderServiceOptions as $serviceCode=>$serviceLabel) { echo '<option value="'.e((string)$serviceCode).'"'.selected((string)($old['service_type'] ?? ''),(string)$serviceCode).'>'.e((string)$serviceLabel).'</option>'; }
        echo '</select></div><div class="w-order-col-3"><label for="orderPackageCount">Anzahl Lademittel *</label><input class="uk-input" id="orderPackageCount" type="number" min="1" step="1" name="package_count" value="'.e((string)($old['package_count'] ?? '')).'" required></div><div class="w-order-col-3"><label for="orderPackageType">Lademittel *</label><select class="uk-select" id="orderPackageType" name="package_type" required><option value="">Bitte wählen</option>';
        foreach ($publicPackageTypes as $packageType) { $packageCode=(string)($packageType['code'] ?? ''); echo '<option value="'.e($packageCode).'" data-length="'.e((string)($packageType['length_cm'] ?? '')).'" data-width="'.e((string)($packageType['width_cm'] ?? '')).'"'.selected((string)($old['package_type'] ?? ''),$packageCode).'>'.e((string)($packageType['name'] ?? $packageCode)).'</option>'; }
        echo '</select></div><div class="w-order-col-4"><label for="orderWeightKg">Gesamtgewicht in kg *</label><input class="uk-input" id="orderWeightKg" inputmode="decimal" name="weight_kg" value="'.e((string)($old['weight_kg'] ?? '')).'" required></div><div class="w-order-col-4"><label for="orderStackable">Stapelbar *</label><select class="uk-select" id="orderStackable" name="stackable" required><option value="">Bitte wählen</option><option value="yes"'.selected((string)($old['stackable'] ?? $orderDefaultStackable ?? ''),'yes').'>Ja</option><option value="no"'.selected((string)($old['stackable'] ?? $orderDefaultStackable ?? ''),'no').'>Nein</option></select></div>'.($orderAllowsDangerousGoods?'<div class="w-order-col-4"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="dangerous_goods" value="1"'.checked(!empty($old['dangerous_goods'])).'><span>Gefahrgut</span></label></div>':'').'<div class="w-order-col-12"><label>Abmessungen in cm</label><div class="w-order-dimensions"><input class="uk-input" id="orderLengthCm" inputmode="decimal" name="length_cm" value="'.e((string)($old['length_cm'] ?? '')).'" placeholder="Länge in cm"><input class="uk-input" id="orderWidthCm" inputmode="decimal" name="width_cm" value="'.e((string)($old['width_cm'] ?? '')).'" placeholder="Breite in cm"><input class="uk-input" inputmode="decimal" name="height_cm" value="'.e((string)($old['height_cm'] ?? '')).'" placeholder="Höhe in cm"></div></div><div class="w-order-col-12"><label>Warenbeschreibung / Lieferdetails</label><textarea class="uk-textarea" name="goods_description" rows="4" placeholder="z. B. Ersatzteile, nicht tauschbare Paletten, besondere Hinweise">'.e((string)($old['goods_description'] ?? '')).'</textarea></div></div></div><div class="w-order-confirmation-note" role="note">Die Durchführung gilt erst nach Rückbestätigung durch die Disposition als bestätigt.</div><div class="w-order-actions"><button class="uk-button uk-button-default" type="button" id="orderTemplateBack">Zurück</button><button class="uk-button w-request-submit" type="submit"'.(!$orderPickupAddress || !$orderDeliveryAddress ? ' disabled' : '').'>Bestellung absenden</button></div></section></form>';
        echo '<script>(function(){var form=document.getElementById("publicOrderTemplate");if(!form)return;var pages=form.querySelectorAll("[data-order-page]");var steps=form.querySelectorAll("[data-order-step]");var accessCode=(form.querySelector("[name=customer_access_code]")||{}).value||"default";var orderStepStorageKey="wenzel.publicOrderTemplate.step:"+accessCode;function show(step){step=step===2?2:1;pages.forEach(function(page){page.classList.toggle("is-active",page.getAttribute("data-order-page")===String(step));});steps.forEach(function(button){button.classList.toggle("is-active",button.getAttribute("data-order-step")===String(step));});try{sessionStorage.setItem(orderStepStorageKey,String(step));}catch(e){}}function validatePage(step){var page=form.querySelector("[data-order-page=\""+step+"\"]");if(!page)return true;var fields=page.querySelectorAll("input[required],select[required],textarea[required]");for(var i=0;i<fields.length;i++){if(!fields[i].checkValidity()){fields[i].reportValidity();return false;}}return true;}document.getElementById("orderTemplateNext").addEventListener("click",function(){if(validatePage(1))show(2);});document.getElementById("orderTemplateBack").addEventListener("click",function(){show(1);});steps.forEach(function(button){button.addEventListener("click",function(){var target=parseInt(button.getAttribute("data-order-step"),10)||1;if(target===1||validatePage(1))show(target);});});var packageType=document.getElementById("orderPackageType");packageType.addEventListener("change",function(){var option=packageType.options[packageType.selectedIndex];if(!option)return;var length=document.getElementById("orderLengthCm");var width=document.getElementById("orderWidthCm");if(option.dataset.length)length.value=option.dataset.length;if(option.dataset.width)width.value=option.dataset.width;});var deliveryDateMode=document.getElementById("orderDeliveryDateMode");var specificDeliveryDate=document.getElementById("orderSpecificDeliveryDate");var deliveryDate=document.getElementById("orderDeliveryDate");function updateDeliveryDateMode(){var specific=deliveryDateMode.value==="specific";specificDeliveryDate.hidden=!specific;deliveryDate.required=specific;if(!specific)deliveryDate.value="";form.querySelectorAll("[data-order-window-options]").forEach(function(root){if(root.dataset.date==="orderDeliveryDate")renderWindowOptions(root);});}function renderWindowOptions(root){var dateInput=document.getElementById(root.dataset.date),fromInput=document.getElementById(root.dataset.from),toInput=document.getElementById(root.dataset.to),schedule={};try{schedule=JSON.parse(root.dataset.schedule||"{}");}catch(e){}if(!dateInput||!dateInput.value){root.hidden=true;root.innerHTML="";return;}var parts=dateInput.value.split("-");var date=new Date(Date.UTC(Number(parts[0]),Number(parts[1])-1,Number(parts[2])));var day=["sun","mon","tue","wed","thu","fri","sat"][date.getUTCDay()];var windows=Array.isArray(schedule[day])?schedule[day]:[];root.hidden=windows.length===0;if(!windows.length){root.innerHTML="";return;}root.innerHTML="<span class=\"w-order-window-options__label\">Verfügbare Zeitfenster für diesen Werktag</span><div class=\"w-order-window-options__buttons\"></div>";var buttons=root.querySelector(".w-order-window-options__buttons");windows.forEach(function(windowData){var button=document.createElement("button");button.type="button";button.className="w-order-window-option";button.textContent=windowData.from+"–"+windowData.to;button.addEventListener("click",function(){fromInput.value=windowData.from;toInput.value=windowData.to;fromInput.dispatchEvent(new Event("change",{bubbles:true}));toInput.dispatchEvent(new Event("change",{bubbles:true}));});buttons.appendChild(button);});}form.querySelectorAll("[data-order-window-options]").forEach(function(root){var dateInput=document.getElementById(root.dataset.date);if(dateInput){dateInput.addEventListener("change",function(){renderWindowOptions(root);});}renderWindowOptions(root);});deliveryDateMode.addEventListener("change",updateDeliveryDateMode);updateDeliveryDateMode();var initialStep=parseInt(form.getAttribute("data-initial-step"),10)||1;if(initialStep!==2){try{var storedStep=parseInt(sessionStorage.getItem(orderStepStorageKey)||"1",10);if(storedStep===2)initialStep=2;}catch(e){}}form.addEventListener("submit",function(){try{sessionStorage.removeItem(orderStepStorageKey);}catch(e){}});show(initialStep);})();</script>';
        $renderPublicEnd();
        exit;
    }
    $renderPublicHead('Transportanfrage oder Bestellung');
    echo $quarterTimeStyles;
    echo '<style>.w-access-code-box{border:1px solid rgba(130,188,33,.34);background:linear-gradient(135deg,#f9fcf6,#eef8e5);border-radius:18px;padding:16px 18px;margin-bottom:18px}.w-access-code-row,.w-address-copy-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:end}.w-access-code-box h3{margin:0 0 5px;font-size:1rem;font-weight:800}.w-access-company{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:10px;color:#24450d;font-weight:700}.w-kind-choice{position:relative;overflow:hidden;border:2px solid rgba(130,188,33,.78);background:linear-gradient(135deg,var(--w-dark),#252b45);border-radius:20px;padding:18px 20px 20px;box-shadow:0 12px 28px rgba(17,20,41,.2),0 0 0 4px rgba(130,188,33,.08)}.w-kind-choice:after{content:"";position:absolute;right:-42px;top:-64px;width:180px;height:180px;border-radius:50%;background:radial-gradient(circle,rgba(130,188,33,.25),rgba(130,188,33,0) 70%);pointer-events:none}.w-kind-choice-head{position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}.w-kind-choice label{display:flex;align-items:center;gap:8px;margin:0!important;font-size:.9rem;text-transform:uppercase;letter-spacing:.055em;color:#fff}.w-kind-choice label .uk-icon{color:var(--w-primary)}.w-kind-required{display:inline-flex;align-items:center;border:1px solid rgba(184,236,131,.36);background:rgba(130,188,33,.16);border-radius:999px;padding:4px 9px;color:#d9f1c4;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em}.w-kind-choice .uk-select{position:relative;z-index:1;min-height:52px!important;border:2px solid rgba(255,255,255,.72)!important;font-size:1.08rem;font-weight:800;color:var(--w-dark);background-color:#fff!important;box-shadow:0 7px 18px rgba(0,0,0,.18)}.w-kind-choice .uk-select:focus{border-color:var(--w-primary)!important;box-shadow:0 0 0 4px rgba(130,188,33,.28)!important}.w-kind-choice-note{position:relative;z-index:1;margin-top:9px;color:rgba(255,255,255,.76);font-size:.86rem;line-height:1.4}.w-dimensions-title{font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#657084;margin-bottom:7px}.w-dimensions-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.w-dimensions-row>.w-col-3{grid-column:auto}.w-public-summary{border:1px solid #dfe6ee;background:#fbfcfe;border-radius:20px;padding:18px;margin-top:4px}.w-public-summary-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:14px}.w-public-summary-head h3{font-size:1.08rem;font-weight:800;margin:0;color:var(--w-dark)}.w-public-summary-head p{margin:4px 0 0;color:var(--w-muted);font-size:.88rem;line-height:1.45}.w-summary-box dl{margin:0}.w-summary-box dt{font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#657084;font-weight:800;margin-top:8px}.w-summary-box dt:first-child{margin-top:0}.w-summary-box dd{margin:2px 0 0;color:#273044;font-weight:700;line-height:1.35;white-space:pre-wrap;overflow-wrap:anywhere}@media(max-width:700px){.w-access-code-row,.w-address-copy-row{grid-template-columns:1fr}.w-access-code-row .uk-button,.w-address-copy-row .uk-button{width:100%}.w-kind-choice-head{align-items:flex-start}.w-dimensions-row{gap:8px}.w-public-summary-head{display:block}}</style>';
    echo '<style>.w-request-card .w-field-invalid{border-color:#c62828!important;background:#fff5f5!important;box-shadow:0 0 0 4px rgba(198,40,40,.12)!important}.w-request-card input[type="checkbox"].w-field-invalid{border-color:#c62828!important;box-shadow:0 0 0 4px rgba(198,40,40,.16)!important}.w-label-invalid{color:#9f1f1f!important}.w-label-invalid:before{content:"!";display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;margin-right:6px;border-radius:50%;background:#c62828;color:#fff;font-size:.72rem;font-weight:900;line-height:1}.w-field-error-message{position:relative;z-index:4;margin-top:8px;padding:8px 10px;border:1px solid rgba(198,40,40,.28);border-radius:10px;background:#fff1f1;color:#8f1d1d;font-size:.8rem;font-weight:750;line-height:1.35;box-shadow:0 7px 18px rgba(127,29,29,.09)}.w-field-error-message:before{content:"";position:absolute;left:18px;top:-6px;width:10px;height:10px;transform:rotate(45deg);border-left:1px solid rgba(198,40,40,.28);border-top:1px solid rgba(198,40,40,.28);background:#fff1f1}.w-request-step.has-errors{border-color:#c62828;background:#fff1f1;color:#8f1d1d;box-shadow:0 0 0 3px rgba(198,40,40,.08)}.w-request-step.has-errors span{color:#c62828}.w-request-step.has-errors.is-active{background:#8f1d1d;color:#fff;border-color:#8f1d1d}.w-request-step.has-errors.is-active span{color:#ffd2d2}.w-kind-choice .w-field-error-message{background:#fff1f1;color:#8f1d1d}.w-kind-choice .w-label-invalid{color:#fff!important}.w-wizard-error{position:fixed;z-index:13000;left:50%;top:20px;transform:translate(-50%,-16px);width:min(620px,calc(100vw - 32px));margin:0!important;padding:8px!important;border:1px solid rgba(198,40,40,.35);border-radius:16px;background:#fff;color:#7f1d1d;box-shadow:0 22px 60px rgba(17,20,41,.3);opacity:0;visibility:hidden;display:grid!important;grid-template-columns:38px minmax(0,1fr) 38px;align-items:center;gap:10px;pointer-events:none;transition:opacity .18s ease,transform .18s ease,visibility .18s ease}.w-wizard-error.is-visible{opacity:1;visibility:visible;transform:translate(-50%,0);pointer-events:auto}.w-wizard-error__icon{display:flex;align-items:center;justify-content:center;align-self:stretch;border-radius:10px;background:#c62828;color:#fff;font-size:1.05rem;font-weight:900}.w-wizard-error__text{padding:10px 6px;font-size:.9rem;font-weight:800;line-height:1.45}.w-wizard-error__close{display:flex;align-items:center;justify-content:center;width:30px;height:30px;padding:0;border:0;border-radius:50%;background:transparent;color:#7f1d1d;font-size:24px;line-height:1;cursor:pointer}.w-wizard-error__close:hover,.w-wizard-error__close:focus{background:#fff1f1;outline:2px solid rgba(198,40,40,.2)}@media(max-width:640px){.w-wizard-error{top:10px;width:calc(100vw - 20px)}}</style>';
    echo '<style>.w-wizard-error{position:fixed;z-index:13000;inset:0;left:0;top:0;width:100%;height:100%;transform:none!important;margin:0!important;padding:24px!important;border:0;border-radius:0;background:rgba(8,10,22,.72);box-shadow:none;display:flex!important;align-items:center;justify-content:center;opacity:0;visibility:hidden;pointer-events:none;cursor:pointer;backdrop-filter:blur(3px);transition:opacity .2s ease,visibility .2s ease}.w-wizard-error.is-visible{opacity:1;visibility:visible;pointer-events:auto;transform:none!important}.w-wizard-error__dialog{width:min(620px,100%);display:grid;grid-template-columns:52px minmax(0,1fr) 38px;align-items:center;gap:12px;padding:12px;border:1px solid rgba(198,40,40,.4);border-radius:20px;background:#fff;color:#7f1d1d;box-shadow:0 28px 90px rgba(0,0,0,.48);cursor:pointer;animation:w-request-modal-in .2s ease-out}.w-wizard-error__icon{min-height:58px;align-self:stretch;border-radius:12px}.w-wizard-error__text{padding:12px 8px;font-size:1rem}.w-wizard-error__close{align-self:start;margin-top:4px}@keyframes w-request-modal-in{from{opacity:.2;transform:translateY(14px) scale(.97)}to{opacity:1;transform:none}}@media(max-width:640px){.w-wizard-error{inset:0;width:100%;height:100%;padding:16px!important}.w-wizard-error__dialog{grid-template-columns:44px minmax(0,1fr) 34px;gap:8px;padding:9px}.w-wizard-error__text{padding:10px 4px;font-size:.92rem}}</style>';
    echo '<style>.w-wizard-error{display:block!important;background:transparent;backdrop-filter:none}.w-wizard-error__spotlight{position:fixed;z-index:0;border:3px solid #fff;border-radius:16px;box-shadow:0 0 0 9999px rgba(8,10,22,.76),0 0 0 7px rgba(198,40,40,.72),0 14px 42px rgba(0,0,0,.34);pointer-events:none;transition:left .2s ease,top .2s ease,width .2s ease,height .2s ease}.w-wizard-error__dialog{position:fixed;z-index:2;left:50%;transform:translateX(-50%);width:min(620px,calc(100vw - 32px));margin:0}.w-wizard-error__dialog.is-above{top:24px;bottom:auto}.w-wizard-error__dialog.is-below{top:auto;bottom:24px}@media(max-width:640px){.w-wizard-error__dialog{width:calc(100vw - 24px)}.w-wizard-error__dialog.is-above{top:12px}.w-wizard-error__dialog.is-below{bottom:12px}}</style>';
    echo '<style>.w-request-conditional-hidden{display:none!important}.w-request-card .wc-switch{display:inline-flex!important;margin-top:4px!important}.w-request-card .wc-switch__control{width:3rem!important;min-width:3rem!important;height:1.75rem!important;min-height:1.75rem!important;margin:0!important;padding:0!important;border-radius:999px!important;background:var(--wc-color-neutral-surface)!important}.w-request-card .wc-switch__control:checked{background:var(--wc-color-primary)!important}</style>';
    if($errors){echo '<div class="w-toast-source" data-w-toast-status="danger" data-w-toast-title="Bitte prüfen" hidden><ul>';foreach($errors as $er)echo '<li>'.e($er).'</li>';echo '</ul></div>';}
    echo '<form method="post" enctype="multipart/form-data" class="w-request-card" id="publicRequestWizard" data-access-loaded="'.($accessContext ? '1' : '0').'" novalidate>'.csrf_field().'<input class="w-hp" name="_website" tabindex="-1" autocomplete="off"><input type="hidden" name="customer_access_code" value="'.e((string)($accessContext['code'] ?? $accessCodeInput)).'"><div class="w-request-card-head"><div><h2>Anfrage oder Bestellung</h2><p>In 5 einfachen Schritten zu den wichtigsten Transportdaten.</p></div><div class="w-request-note">Pflichtfelder sind mit * markiert.</div></div><div class="w-request-steps" role="tablist"><button type="button" class="w-request-step is-active" data-step-target="0"><span>Schritt 1</span>Kontakt</button><button type="button" class="w-request-step" data-step-target="1"><span>Schritt 2</span>Absender</button><button type="button" class="w-request-step" data-step-target="2"><span>Schritt 3</span>Empfänger</button><button type="button" class="w-request-step" data-step-target="3"><span>Schritt 4</span>Sendung</button><button type="button" class="w-request-step" data-step-target="4"><span>Schritt 5</span>Absenden</button></div><div class="w-request-progress" aria-hidden="true"><span id="requestWizardProgress"></span></div><div class="w-wizard-error" id="requestWizardError" role="alertdialog" aria-modal="true" aria-live="assertive"><div class="w-wizard-error__spotlight" id="requestWizardSpotlight" aria-hidden="true"></div><div class="w-wizard-error__dialog" id="requestWizardErrorDialog"><span class="w-wizard-error__icon" aria-hidden="true">!</span><span class="w-wizard-error__text" id="requestWizardErrorText"></span><button class="w-wizard-error__close" type="button" id="requestWizardErrorClose" aria-label="Hinweis schließen">×</button></div></div>';

    echo '<section class="w-wizard-page is-active" data-step="0"><div class="w-page-intro"><strong>Kontaktdaten</strong><span>Mit Kundencode Unternehmensdaten laden oder die Angaben manuell erfassen.</span></div><div class="w-request-grid">';
    echo '<div class="w-col-12"><div class="w-access-code-box"><h3>Kundencode</h3><div class="w-request-note">Mit Ihrem Unternehmenscode werden Firmendaten und Ansprechpartner ohne Anmeldung geladen.</div><div class="w-access-code-row uk-margin-small-top"><div><label for="publicCustomerAccessCode">Code eingeben</label><input class="uk-input" id="publicCustomerAccessCode" type="text" value="'.e((string)($accessContext['code'] ?? $accessCodeInput)).'" placeholder="WZL-XXXX-XXXX-XXXX-XXXX" autocomplete="off"></div><button class="uk-button uk-button-default w-vat-btn" type="button" id="publicCustomerAccessLoad"><span uk-icon="unlock"></span> Daten laden</button></div>';
    if ($accessContext) { echo '<div class="w-access-company"><span uk-icon="check"></span><span>'.e((string)$accessContext['name']).' wurde geladen.</span><a class="uk-button uk-button-text uk-button-small" id="publicCustomerAccessReset" href="'.e($publicRequestPath).'?reset_customer=1">Zuordnung lösen</a></div>'; }
    elseif ($accessError !== '') { echo '<div class="w-vat-result is-error">'.e($accessError).'</div>'; }
    echo '</div></div>';
    echo '<div class="w-col-12"><div class="w-kind-choice"><div class="w-kind-choice-head"><label class="w-required" for="req_request_kind"><span uk-icon="file-edit"></span> Art des Formulars</label><span class="w-kind-required">Pflichtfeld</span></div><select class="uk-select" id="req_request_kind" name="request_kind" data-required="1"><option value=""'.selected((string)($old['request_kind']??''),'').'>Bitte auswählen</option><option value="request"'.selected((string)($old['request_kind']??''),'request').'>Anfrage</option><option value="order"'.selected((string)($old['request_kind']??''),'order').'>Bestellung</option></select><div class="w-kind-choice-note">Bitte zuerst festlegen, ob die Daten als Anfrage oder als direkte Bestellung übermittelt werden.</div></div></div>';
    if ($accessContext) {
        echo '<div class="w-col-12"><label for="req_customer_contact_id">Ansprechpartner auswählen</label>';
        if ($accessContacts) {
            echo '<select class="uk-select" id="req_customer_contact_id" name="customer_contact_id">';
            echo '<option value="0"'.selected($accessSelectedContactId,0).'>Andere Person / Kontaktdaten manuell eingeben</option>';
            foreach ($accessContacts as $accessContactRow) {
                $accessContactName=trim((string)($accessContactRow['title'] ?? '').' '.(string)($accessContactRow['first_name'] ?? '').' '.(string)($accessContactRow['last_name'] ?? ''));
                $accessContactMeta=trim((string)($accessContactRow['position'] ?? '') ?: (string)($accessContactRow['department'] ?? ''));
                $accessContactEmail=trim((string)($accessContactRow['email'] ?? ''));
                $accessContactPhone=(string)(($accessContactRow['phone'] ?? '') ?: ($accessContactRow['mobile'] ?? ''));
                $accessContactLabel=$accessContactName !== '' ? $accessContactName : 'Ansprechpartner';
                if ($accessContactMeta !== '') { $accessContactLabel .= ' · '.$accessContactMeta; }
                if ($accessContactEmail !== '') { $accessContactLabel .= ' · '.$accessContactEmail; }
                echo '<option value="'.(int)$accessContactRow['id'].'"'.selected($accessSelectedContactId,(int)$accessContactRow['id']).' data-name="'.e($accessContactName).'" data-email="'.e($accessContactEmail).'" data-phone="'.e($accessContactPhone).'">'.e($accessContactLabel).'</option>';
            }
            echo '</select><div class="w-request-note uk-margin-small-top">Nach der Auswahl werden Name, E-Mail-Adresse und Telefonnummer automatisch übernommen. Die Angaben können für diese Anfrage angepasst werden.</div>';
        } else {
            echo '<select class="uk-select" id="req_customer_contact_id" disabled><option>Keine gespeicherten Ansprechpartner vorhanden</option></select><input type="hidden" name="customer_contact_id" value="0"><div class="w-request-note uk-margin-small-top">Für dieses Unternehmen ist noch kein aktiver Ansprechpartner gespeichert. Bitte die Kontaktdaten darunter manuell eingeben.</div>';
        }
        echo '</div>';
    }
    echo '<div class="w-col-12"><label for="req_uid_number">UID-Nummer</label><div class="w-vat-row"><input class="uk-input" id="req_uid_number" name="uid_number" value="'.e((string)($old['uid_number']??'')).'" placeholder="z. B. ATU12345678" autocomplete="off"><button class="uk-button uk-button-default w-vat-btn" type="button" id="publicVatCheckBtn">Firmendaten laden</button></div><div class="w-vat-result" id="publicVatResult"></div></div>';
    $field('company_name','Firma',true,'text','w-col-6','autocomplete="organization"');
    $field('contact_name','Ansprechpartner',true,'text','w-col-6','autocomplete="name"');
    $field('email','E-Mail',true,'email','w-col-6','autocomplete="email"');
    $field('phone','Telefon',true,'text','w-col-6','autocomplete="tel"');
    $field('street','Straße',false,'text','w-col-6','autocomplete="street-address"');
    $field('zip','PLZ',false,'text','w-col-3','autocomplete="postal-code"');
    $field('city','Ort',false,'text','w-col-3','autocomplete="address-level2"');
    $countryLive('country_code','Land',false,'w-col-3');
    echo '</div></section>';

    echo '<section class="w-wizard-page" data-step="1"><div class="w-page-intro"><strong>Absender</strong><span>Wo wird die Sendung abgeholt?</span></div><div class="w-request-grid">';
    $select('service_type','Leistung',[ ''=>'Bitte wählen','general_cargo'=>'Stückgut / Palettenversand','ftl_ltl'=>'Teil- & Komplettladung','warehouse'=>'Lagerlogistik','sea'=>'Seefracht','rail_intermodal'=>'Schiene / Intermodal','other'=>'Sonstiges'],true,'w-col-12');
    echo '<div class="w-col-12">';
    if ($accessAddresses) {
        echo '<div class="w-address-copy-row"><div><label for="publicCustomerPickupAddress">Kundenadresse auswählen</label><select class="uk-select" id="publicCustomerPickupAddress">';
        foreach ($accessAddresses as $addressRow) {
            $place = trim((string)($addressRow['zip'] ?? '').' '.(string)($addressRow['city'] ?? ''));
            $addressText = implode(', ', array_values(array_filter([trim((string)($addressRow['street'] ?? '')), $place, strtoupper(trim((string)($addressRow['country_code'] ?? '')))], static fn($value): bool => $value !== '')));
            echo '<option value="'.(int)($addressRow['id'] ?? 0).'" data-company="'.e((string)($addressRow['name'] ?? $accessContext['name'] ?? '')).'" data-street="'.e((string)($addressRow['street'] ?? '')).'" data-zip="'.e((string)($addressRow['zip'] ?? '')).'" data-city="'.e((string)($addressRow['city'] ?? '')).'" data-country="'.e((string)($addressRow['country_code'] ?? 'AT')).'" data-loading-from="'.e(wenzel_public_request_quarter_time_normalize((string)($addressRow['default_loading_time_from'] ?? ''))).'" data-loading-to="'.e(wenzel_public_request_quarter_time_normalize((string)($addressRow['default_loading_time_to'] ?? ''))).'">'.e((string)($addressRow['label'] ?? 'Adresse').($addressText !== '' ? ' · '.$addressText : '')).'</option>';
        }
        echo '</select></div><button class="uk-button uk-button-default w-button-secondary" type="button" id="copyCustomerAddressToPickup"><span uk-icon="copy"></span> Kundenadresse übernehmen</button></div><div class="w-request-note uk-margin-small-top">Hauptadresse, Niederlassung oder eine andere gespeicherte Kundenadresse als Absender übernehmen.</div>';
    } else {
        echo '<button class="uk-button uk-button-default w-button-secondary" type="button" id="copyCustomerAddressToPickup"><span uk-icon="copy"></span> Kundenadresse übernehmen</button><div class="w-request-note uk-margin-small-top">Übernimmt Firma, Straße, PLZ, Ort und Land aus den Kontaktdaten als Absenderadresse.</div>';
    }
    echo '</div>';
    $field('pickup_company','Abholfirma / Standort',false,'text','w-col-6');
    $field('pickup_street','Straße',false,'text','w-col-6');
    $field('pickup_zip','PLZ',true,'text','w-col-3');
    $field('pickup_city','Ort',true,'text','w-col-6');
    $countryLive('pickup_country','Land',true,'w-col-3');
    $field('pickup_date','Abholtermin',false,'date','w-col-4');
    $quarterTimeField('pickup_time_from','Zeitfenster von');
    $quarterTimeField('pickup_time_to','Zeitfenster bis');
    $field('pickup_time_details','Zeitfenster Details',false,'text','w-col-12','placeholder="z. B. Aviso erforderlich, nur vormittags, Rampe 3"');
    $select('pickup_equipment','Ausstattung Abholung',[''=>'Keine Angabe','ramp'=>'Rampe','forklift'=>'Stapler','tail_lift'=>'Ladebordwand benötigt','crane'=>'Kran / Sondergerät','other'=>'Sonstiges'],false,'w-col-6');
    echo '</div></section>';

    echo '<section class="w-wizard-page" data-step="2"><div class="w-page-intro"><strong>Empfänger</strong><span>Wohin soll die Sendung geliefert werden?</span></div><div class="w-request-grid">';
    $select('delivery_customer_type','Empfänger',['company'=>'Firmenkunde','private'=>'Privatkunde'],true,'w-col-12');
    if ($accessAddresses) {
        echo '<div class="w-col-12"><div class="w-address-copy-row"><div><label for="publicCustomerDeliveryAddress">Kundenadresse auswählen</label><select class="uk-select" id="publicCustomerDeliveryAddress">';
        foreach ($accessAddresses as $addressRow) {
            $place = trim((string)($addressRow['zip'] ?? '').' '.(string)($addressRow['city'] ?? ''));
            $addressText = implode(', ', array_values(array_filter([trim((string)($addressRow['street'] ?? '')), $place, strtoupper(trim((string)($addressRow['country_code'] ?? '')))], static fn($value): bool => $value !== '')));
            echo '<option value="'.(int)($addressRow['id'] ?? 0).'" data-company="'.e((string)($addressRow['name'] ?? $accessContext['name'] ?? '')).'" data-street="'.e((string)($addressRow['street'] ?? '')).'" data-zip="'.e((string)($addressRow['zip'] ?? '')).'" data-city="'.e((string)($addressRow['city'] ?? '')).'" data-country="'.e((string)($addressRow['country_code'] ?? 'AT')).'" data-equipment="'.e(wenzel_public_request_equipment_normalize((string)($addressRow['default_delivery_equipment'] ?? ''))).'" data-loading-from="'.e(wenzel_public_request_quarter_time_normalize((string)($addressRow['default_loading_time_from'] ?? ''))).'" data-loading-to="'.e(wenzel_public_request_quarter_time_normalize((string)($addressRow['default_loading_time_to'] ?? ''))).'">'.e((string)($addressRow['label'] ?? 'Adresse').($addressText !== '' ? ' · '.$addressText : '')).'</option>';
        }
        echo '</select></div><button class="uk-button uk-button-default w-button-secondary" type="button" id="copyCustomerAddressToDelivery"><span uk-icon="copy"></span> Kundenadresse übernehmen</button></div><div class="w-request-note uk-margin-small-top">Hauptadresse, Niederlassung oder eine andere gespeicherte Kundenadresse als Empfänger übernehmen. Die Angaben bleiben frei bearbeitbar.</div></div>';
    }
    $field('delivery_company','Lieferfirma / Standort',false,'text','w-col-6');
    $field('delivery_phone','Telefon Empfänger',false,'text','w-col-6','autocomplete="tel" data-private-required="1" data-label="Telefon Empfänger"');
    $oldDeliveryAvisoType = PublicRequestTransitTimeService::normalizeAvisoType((string)($old['delivery_aviso_type'] ?? ''), !empty($old['delivery_aviso_requested']));
    echo '<div class="w-col-12"><label for="req_delivery_aviso_type" id="deliveryAvisoLabel">Aviso</label><select class="uk-select" name="delivery_aviso_type" id="req_delivery_aviso_type" data-label="Aviso"><option value="none"'.selected($oldDeliveryAvisoType,'none').'>Kein Aviso</option><option value="depot"'.selected($oldDeliveryAvisoType,'depot').'>Depotaviso</option><option value="driver"'.selected($oldDeliveryAvisoType,'driver').'>Fahreraviso</option></select><div class="w-request-note" id="deliveryAvisoHint" aria-live="polite"></div></div>';
    $field('delivery_street','Straße',false,'text','w-col-6');
    $field('delivery_zip','PLZ',true,'text','w-col-3');
    $field('delivery_city','Ort',true,'text','w-col-6');
    $countryLive('delivery_country','Land',true,'w-col-3');
    $field('delivery_date','Liefertermin',false,'date','w-col-4');
    $quarterTimeField('delivery_time_from','Zeitfenster von');
    $quarterTimeField('delivery_time_to','Zeitfenster bis');
    $field('delivery_time_details','Zeitfenster Details',false,'text','w-col-12','placeholder="z. B. telefonisches Aviso, keine Zustellung nach 16:00"');
    $select('delivery_equipment','Ausstattung Lieferung',[''=>'Keine Angabe'] + wenzel_public_request_equipment_options(),false,'w-col-6');
    echo '</div></section>';

    echo '<section class="w-wizard-page" data-step="3"><div class="w-page-intro"><strong>Sendungsdaten</strong><span>Die wichtigsten Daten für eine schnelle Einschätzung und Angebotserstellung.</span></div><div class="w-request-grid">';
    $field('package_count','Anzahl Lademittel',true,'number','w-col-3','min="1" step="1"');
    echo '<div class="w-col-5"><label class="w-required" for="req_package_type">Lademittel</label><select class="uk-select" id="req_package_type" name="package_type" data-required="1"><option value="">Bitte wählen</option>';
    foreach ($publicPackageTypes as $packageTypeRow) {
        $packageCode = trim((string)($packageTypeRow['code'] ?? ''));
        if ($packageCode === '') { continue; }
        echo '<option value="'.e($packageCode).'" data-length-cm="'.e((string)($packageTypeRow['length_cm'] ?? '')).'" data-width-cm="'.e((string)($packageTypeRow['width_cm'] ?? '')).'"'.selected((string)($old['package_type'] ?? ''),$packageCode).'>'.e((string)($packageTypeRow['name'] ?? $packageCode)).'</option>';
    }
    echo '</select></div>';
    $field('weight_kg','Gewicht gesamt kg',true,'text','w-col-4');$select('stackable','Stapelbar',[''=>'Bitte wählen','yes'=>'Ja','no'=>'Nein','unknown'=>'Unbekannt'],true,'w-col-4');
    echo '<div class="w-col-4"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="dangerous_goods" value="1"'.checked(!empty($old['dangerous_goods'])).'><span>Gefahrgut</span></label></div>';
    echo '<div class="w-col-12"><div class="w-dimensions-title">Abmessungen in cm</div><div class="w-dimensions-row">';
    $field('length_cm','Länge',false,'text','w-col-3','inputmode="decimal" placeholder="Länge in cm"');$field('width_cm','Breite',false,'text','w-col-3','inputmode="decimal" placeholder="Breite in cm"');$field('height_cm','Höhe',false,'text','w-col-3','inputmode="decimal" placeholder="Höhe in cm"');
    echo '</div></div>';
    $field('loading_meter','Lademeter',false,'text','w-col-3');
    $field('volume_m3','Volumen m³',false,'text','w-col-3');$field('goods_value','Warenwert EUR',false,'text','w-col-3');
    echo '<div class="w-col-12"><label for="req_goods_description">Beschreibung der Ware</label><textarea class="uk-textarea" id="req_goods_description" name="goods_description" rows="3">'.e((string)($old['goods_description']??'')).'</textarea></div>';
    echo '</div></section>';

    echo '<section class="w-wizard-page" data-step="4"><div class="w-page-intro"><strong>Prüfen und absenden</strong><span>Zusatzinfos, Uploads und Zustimmung. Danach wird der Vorgang direkt als Lead im System angelegt.</span></div><div class="w-request-grid">';
    echo '<div class="w-col-12"><label for="req_notes">Bemerkung</label><textarea class="uk-textarea" id="req_notes" name="notes" rows="4">'.e((string)($old['notes']??'')).'</textarea></div><div class="w-col-12"><label>Dateien hochladen</label><input class="uk-input" type="file" name="attachments[]" multiple accept=".pdf,.xls,.xlsx,.csv,.jpg,.jpeg,.png"><div class="w-request-note">Erlaubt: PDF, XLS/XLSX, CSV, JPG/PNG bis ca. 12 MB je Datei.</div></div>';
    echo '<div class="w-col-12"><div class="w-public-summary" id="publicRequestSummary"><div class="w-public-summary-head"><div><h3>Zusammenfassung</h3><p>Bitte prüfen Sie die Angaben vor dem Absenden.</p></div><span class="w-request-note">Korrekturen über Zurück oder die Schritte oben.</span></div><div class="w-summary-grid" id="publicRequestSummaryGrid"></div></div></div>';
    $isOrderForm = (string)($old['request_kind'] ?? '') === 'order';
    echo '<div class="w-col-12"><div class="w-final-consent"><label class="w-checkline"><input class="uk-checkbox" type="checkbox" name="privacy_accepted" value="1" data-required="1"'.checked(!empty($old['privacy_accepted'])).'> Ich stimme zu, dass meine Angaben zur Bearbeitung dieses Vorgangs verarbeitet werden.</label><label class="wc-switch uk-margin-small-top'.($isOrderForm?' w-request-conditional-hidden':'').'" id="phoneContactRequestedLine"><input class="wc-switch__control" type="checkbox" name="phone_contact_requested" value="1"'.checked(!$isOrderForm && !empty($old['phone_contact_requested'])).'><span>Ich möchte telefonisch kontaktiert werden.</span></label><label class="w-checkline uk-margin-small-top'.($isOrderForm?'':' w-request-conditional-hidden').'" id="orderDispatchConfirmationLine"><input class="uk-checkbox" type="checkbox" name="order_dispatch_confirmation" value="1" data-label="Dispositionsbestätigung"'.checked(!empty($old['order_dispatch_confirmation'])).'> Ob die beauftragte Durchführung der Logistikdienstleistung tatsächlich durchgeführt werden kann, wird von der Disposition geprüft und gilt erst als beauftragt, wenn diese rückbestätigt wurde.</label></div></div>';
    echo '</div></section>';

    echo '<div class="w-request-actions"><button class="uk-button uk-button-default w-button-secondary" type="button" id="requestWizardPrev">Zurück</button><div class="w-request-note" id="requestWizardHint">Schritt 1 von 5</div><button class="uk-button w-request-submit" type="button" id="requestWizardNext">Weiter</button><button class="uk-button w-request-submit" type="submit" id="requestWizardSubmit" style="display:none" data-request-label="Anfrage senden" data-order-label="Bestellung senden">Anfrage senden</button></div></form>';
    echo '<script>window.WENZEL_PUBLIC_COUNTRIES='.json_encode($countryOptions, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';</script>';
    echo <<<'HTML'
<script>
(function(){
  var form=document.getElementById('publicRequestWizard');
  if(!form){return;}
  var pages=[].slice.call(form.querySelectorAll('.w-wizard-page'));
  var steps=[].slice.call(form.querySelectorAll('.w-request-step'));
  var progress=document.getElementById('requestWizardProgress');
  var prev=document.getElementById('requestWizardPrev');
  var next=document.getElementById('requestWizardNext');
  var submit=document.getElementById('requestWizardSubmit');
  var hint=document.getElementById('requestWizardHint');
  var err=document.getElementById('requestWizardError');
  var errText=document.getElementById('requestWizardErrorText');
  var errClose=document.getElementById('requestWizardErrorClose');
  var errDialog=document.getElementById('requestWizardErrorDialog');
  var errSpotlight=document.getElementById('requestWizardSpotlight');
  var spotlightField=null;
  if(err&&err.parentNode!==document.body){document.body.appendChild(err);}
  var wizardStepStorageKey='wenzel.publicRequestWizard.step';
  var current=0;
  try{
    var storedWizardStep=parseInt(sessionStorage.getItem(wizardStepStorageKey)||'0',10);
    if(Number.isFinite(storedWizardStep)){current=Math.max(0,Math.min(pages.length-1,storedWizardStep));}
  }catch(e){}
  if(form.getAttribute('data-access-loaded')==='1' && /(?:^|[?&])code=/.test(window.location.search)){
    current=0;
    try{sessionStorage.setItem(wizardStepStorageKey,'0');}catch(e){}
    var cleanBase=(window.location.pathname.indexOf('/request')===0)?'/request':'/anfrage';
    try{window.history.replaceState(null,'',cleanBase);}catch(e){}
  }
  function toast(message,status,title){
    status=status||'primary';
    if(window.WenzelToast&&WenzelToast.show){WenzelToast.show({message:message,status:status,title:title||'',timeout:5200});return;}
    if(window.UIkit&&UIkit.notification){UIkit.notification({message:message,status:status,timeout:5200});return;}
    var stack=document.getElementById('w-toast-stack');
    if(!stack){stack=document.createElement('div');stack.id='w-toast-stack';stack.className='w-toast-stack';stack.setAttribute('role','region');stack.setAttribute('aria-label','Systemmeldungen');document.body.appendChild(stack);}
    var item=document.createElement('article');
    item.className='w-toast w-toast--'+(['success','danger','warning','primary'].indexOf(status)>=0?status:'primary');
    item.style.setProperty('--w-toast-time','5200ms');
    item.innerHTML='<div class="w-toast__icon">!</div><div class="w-toast__content"><strong class="w-toast__title"></strong><div class="w-toast__message"></div></div><button type="button" class="w-toast__close" aria-label="Meldung schließen">×</button><div class="w-toast__progress" aria-hidden="true"></div>';
    item.querySelector('.w-toast__title').textContent=title||'Hinweis';
    item.querySelector('.w-toast__message').textContent=String(message||'').replace(/<[^>]+>/g,'');
    item.querySelector('.w-toast__close').addEventListener('click',function(){item.remove();});
    stack.appendChild(item);
    window.setTimeout(function(){item.remove();},5200);
  }
  function showError(msg){
    if(errText){errText.textContent=msg;}
    if(err){err.classList.add('is-visible');}
  }
  function clearError(){
    if(errText){errText.textContent='';}
    if(err){err.classList.remove('is-visible');}
    spotlightField=null;
  }
  if(err){err.addEventListener('click',clearError);}
  document.addEventListener('keydown',function(event){if(event.key==='Escape'&&err&&err.classList.contains('is-visible')){clearError();}});
  function cssEscape(value){
    if(window.CSS&&CSS.escape){return CSS.escape(value);}
    return String(value).replace(/"/g,'\\"');
  }
  function labelFor(el){
    if(el.getAttribute&&el.getAttribute('data-label')){return el.getAttribute('data-label');}
    if(el.type==='checkbox'){
      var checkboxLabel=el.closest('label');
      if(checkboxLabel){return String(checkboxLabel.textContent||'Bestätigung').trim();}
    }
    var id=el.id;
    if(id){
      var lab=form.querySelector('label[for="'+cssEscape(id)+'"]');
      if(lab){return lab.textContent.replace(' *','').trim();}
    }
    return el.name||'Feld';
  }
  function visualField(el){
    if(el&&el.type==='hidden'&&el.id){
      return form.querySelector('[data-country-for="'+cssEscape(el.id)+'"]')||el;
    }
    return el;
  }
  function fieldLabel(el){
    var target=visualField(el);
    if(target&&target.id){
      var label=form.querySelector('label[for="'+cssEscape(target.id)+'"]');
      if(label){return label;}
    }
    return target&&target.type==='checkbox'?target.closest('label'):null;
  }
  function fieldErrorId(el){
    return 'request-error-'+String(el.id||el.name||'field').replace(/[^a-zA-Z0-9_-]/g,'-');
  }
  function clearFieldError(el){
    if(!el){return;}
    var target=visualField(el);
    if(target){target.classList.remove('w-field-invalid');target.removeAttribute('aria-invalid');target.removeAttribute('aria-describedby');}
    var label=fieldLabel(el);
    if(label){label.classList.remove('w-label-invalid');}
    var message=document.getElementById(fieldErrorId(el));
    if(message){message.remove();}
  }
  function markFieldError(el,message){
    var target=visualField(el);
    if(!target){return;}
    clearFieldError(el);
    target.classList.add('w-field-invalid');
    target.setAttribute('aria-invalid','true');
    var label=fieldLabel(el);
    if(label){label.classList.add('w-label-invalid');}
    var note=document.createElement('div');
    note.className='w-field-error-message';
    note.id=fieldErrorId(el);
    note.setAttribute('role','alert');
    note.textContent=message;
    target.setAttribute('aria-describedby',note.id);
    var container=target.type==='checkbox'?(target.closest('label')||target.parentElement):target.parentElement;
    if(container&&container.parentNode&&target.type==='checkbox'){container.parentNode.insertBefore(note,container.nextSibling);}
    else if(container){container.appendChild(note);}
  }
  function clearPageFieldErrors(page){
    if(!page){return;}
    [].slice.call(page.querySelectorAll('.w-field-error-message')).forEach(function(note){note.remove();});
    [].slice.call(page.querySelectorAll('.w-field-invalid')).forEach(function(field){field.classList.remove('w-field-invalid');field.removeAttribute('aria-invalid');field.removeAttribute('aria-describedby');});
    [].slice.call(page.querySelectorAll('.w-label-invalid')).forEach(function(label){label.classList.remove('w-label-invalid');});
  }
  function focusInvalidField(el){
    var target=visualField(el);
    if(!target){return;}
    spotlightField=el;
    positionErrorSpotlight(el);
    window.requestAnimationFrame(function(){
      try{target.scrollIntoView({behavior:'smooth',block:'center'});}catch(e){}
      window.setTimeout(function(){positionErrorSpotlight(el);try{target.focus({preventScroll:true});}catch(e){try{target.focus();}catch(ignore){}}},260);
    });
  }
  function positionErrorSpotlight(el){
    var target=visualField(el);
    if(!target||!errSpotlight){return;}
    var area=target.closest('.w-kind-choice')||target.closest('.w-final-consent')||target.parentElement||target;
    var rect=area.getBoundingClientRect();
    var padding=10;
    var left=Math.max(8,rect.left-padding);
    var top=Math.max(8,rect.top-padding);
    var right=Math.min(window.innerWidth-8,rect.right+padding);
    var bottom=Math.min(window.innerHeight-8,rect.bottom+padding);
    errSpotlight.style.left=left+'px';
    errSpotlight.style.top=top+'px';
    errSpotlight.style.width=Math.max(32,right-left)+'px';
    errSpotlight.style.height=Math.max(32,bottom-top)+'px';
    if(errDialog){
      var fieldMiddle=(top+bottom)/2;
      errDialog.classList.toggle('is-above',fieldMiddle>window.innerHeight/2);
      errDialog.classList.toggle('is-below',fieldMiddle<=window.innerHeight/2);
    }
  }
  window.addEventListener('resize',function(){if(err&&err.classList.contains('is-visible')&&spotlightField){positionErrorSpotlight(spotlightField);}});
  function requiredFieldMessage(el){
    var label=labelFor(el);
    if(el.type==='checkbox'){return 'Bitte bestätigen: '+label+'.';}
    if(el.tagName&&el.tagName.toLowerCase()==='select'){return 'Bitte auswählen: '+label+'.';}
    return 'Bitte ausfüllen: '+label+'.';
  }
  function updateDeliveryPhoneRequired(){
    var type=form.querySelector('[name="delivery_customer_type"]');
    var phone=form.querySelector('[name="delivery_phone"]');
    if(!phone){return;}
    var required=!!(type&&type.value==='private');
    if(required){phone.setAttribute('data-required','1');}
    else{phone.removeAttribute('data-required');}
    var lab=form.querySelector('label[for="'+cssEscape(phone.id)+'"]');
    if(lab){lab.classList.toggle('w-required',required);}
  }
  function workingDaysInclusive(){
    var pickup=form.querySelector('[name="pickup_date"]');
    var delivery=form.querySelector('[name="delivery_date"]');
    if(!pickup||!delivery||!pickup.value||!delivery.value){return null;}
    function parseDateParts(value){
      var match=String(value||'').match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
      if(!match){return null;}
      var year=parseInt(match[1],10), month=parseInt(match[2],10), day=parseInt(match[3],10);
      if(!year||month<1||month>12||day<1||day>31){return null;}
      var utc=Date.UTC(year,month-1,day);
      var check=new Date(utc);
      if(check.getUTCFullYear()!==year||check.getUTCMonth()!==month-1||check.getUTCDate()!==day){return null;}
      return {year:year,month:month,day:day,utc:utc};
    }
    var pickupDate=parseDateParts(pickup.value);
    var deliveryDate=parseDateParts(delivery.value);
    if(!pickupDate||!deliveryDate){return null;}
    var diffDays=Math.round((deliveryDate.utc-pickupDate.utc)/86400000);
    if(diffDays<0){return 0;}
    var days=0;
    for(var i=0;i<=diffDays;i++){
      var current=new Date(pickupDate.utc+(i*86400000));
      var weekday=current.getUTCDay();
      if(weekday>=1&&weekday<=5){days++;}
    }
    return days;
  }
  function isPrivateDelivery(){
    var type=form.querySelector('[name="delivery_customer_type"]');
    return !!(type&&type.value==='private');
  }
  function isOrderRequest(){
    var kind=form.querySelector('[name="request_kind"]');
    return !!(kind&&kind.value==='order');
  }
  function updateRequestKindSpecificFields(){
    var isOrder=isOrderRequest();
    var phoneLine=document.getElementById('phoneContactRequestedLine');
    var phone=form.querySelector('[name="phone_contact_requested"]');
    var orderLine=document.getElementById('orderDispatchConfirmationLine');
    var orderConfirm=form.querySelector('[name="order_dispatch_confirmation"]');
    if(phoneLine){phoneLine.classList.toggle('w-request-conditional-hidden',isOrder);}
    if(phone&&isOrder){phone.checked=false;}
    if(orderLine){orderLine.classList.toggle('w-request-conditional-hidden',!isOrder);}
    if(orderConfirm){
      if(isOrder){orderConfirm.setAttribute('data-required','1');}
      else{orderConfirm.removeAttribute('data-required');orderConfirm.checked=false;}
    }
  }
  function avisoTransitError(){
    var aviso=form.querySelector('[name="delivery_aviso_type"]');
    if(!aviso||aviso.value==='none'){return '';}
    var workingDays=workingDaysInclusive();
    if(workingDays===null){return '';}
    var minimum=aviso.value==='depot'?3:2;
    if(workingDays>=minimum){return '';}
    if(aviso.value==='depot'&&workingDays===2){
      return 'Bei 2 Tagen Laufzeit ist kein Depotaviso möglich. Bitte Fahreraviso wählen.';
    }
    return (aviso.value==='depot'?'Depotaviso':'Fahreraviso')+' benötigt mindestens '+minimum+' Werktage Laufzeit zwischen Abholung und Zustellung.';
  }
  function updateDeliveryAvisoRules(){
    var type=form.querySelector('[name="delivery_customer_type"]');
    var aviso=form.querySelector('[name="delivery_aviso_type"]');
    var hint=document.getElementById('deliveryAvisoHint');
    var label=document.getElementById('deliveryAvisoLabel');
    if(!aviso){return;}
    var privateCustomer=isPrivateDelivery();
    var noneOption=aviso.querySelector('option[value="none"]');
    if(noneOption){noneOption.textContent=privateCustomer?'Bitte Aviso wählen':'Kein Aviso';}
    if(privateCustomer){aviso.setAttribute('data-required','1');}
    else{aviso.removeAttribute('data-required');}
    var transitError=avisoTransitError();
    if(hint){
      hint.textContent=transitError||(privateCustomer?'Bei B2C ist ein Aviso Pflicht. Bei Fahreraviso beträgt die kürzeste Regellaufzeit 2 Werktage, bei Depotaviso 3 Werktage. Abhängig von Produkt und Destination. Ob die gewünschte Laufzeit durchführbar ist, kann erst durch die Disposition geklärt werden.':'Bei Fahreraviso beträgt die kürzeste Regellaufzeit 2 Werktage, bei Depotaviso 3 Werktage. Abhängig von Produkt und Destination. Ob die gewünschte Laufzeit durchführbar ist, kann erst durch die Disposition geklärt werden.');
    }
    if(label){label.classList.toggle('w-required',privateCustomer);}
  }
  function validatePage(index){
    clearError();
    updateDeliveryPhoneRequired();
    updateDeliveryAvisoRules();
    updateRequestKindSpecificFields();
    var page=pages[index];
    clearPageFieldErrors(page);
    var invalid=[];
    var aviso=form.querySelector('[name="delivery_aviso_type"]');
    var transitError=avisoTransitError();
    if(aviso&&page.contains(aviso)&&transitError){
      markFieldError(aviso,transitError);
      invalid.push(aviso);
    }
    var required=[].slice.call(page.querySelectorAll('[data-required="1"]'));
    for(var i=0;i<required.length;i++){
      var el=required[i];
      var ok=true;
      if(el.type==='checkbox'){ok=el.checked;} else if(el.name==='delivery_aviso_type'&&isPrivateDelivery()){ok=String(el.value||'')!=='none';} else {ok=String(el.value||'').trim()!=='';}
      if(ok&&el.type==='email'){ok=/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(el.value||''));}
      if(!ok){
        var fieldMessage=el.type==='email'&&String(el.value||'').trim()!==''?'Bitte eine gültige E-Mail-Adresse eingeben.':requiredFieldMessage(el);
        markFieldError(el,fieldMessage);
        invalid.push(el);
      }
    }
    if(invalid.length){
      if(steps[index]){steps[index].classList.add('has-errors');}
      showError(invalid.length===1?'Bitte ergänzen Sie das markierte Pflichtfeld.':'Bitte ergänzen Sie die '+invalid.length+' markierten Pflichtfelder.');
      focusInvalidField(invalid[0]);
      return false;
    }
    if(steps[index]){steps[index].classList.remove('has-errors');}
    return true;
  }
  function render(){
    updateDeliveryPhoneRequired();
    updateDeliveryAvisoRules();
    updateRequestKindSpecificFields();
    pages.forEach(function(p,i){p.classList.toggle('is-active',i===current);});
    steps.forEach(function(s,i){s.classList.toggle('is-active',i===current);s.classList.toggle('is-done',i<current);});
    if(progress){progress.style.width=((current+1)/pages.length*100)+'%';}
    if(prev){prev.style.visibility=current===0?'hidden':'visible';}
    if(next){next.style.display=current===pages.length-1?'none':'inline-flex';}
    if(submit){submit.style.display=current===pages.length-1?'inline-flex':'none';}
    if(hint){hint.textContent='Schritt '+(current+1)+' von '+pages.length;}
    try{sessionStorage.setItem(wizardStepStorageKey,String(current));}catch(e){}
    updateSubmitLabel();
    if(current===pages.length-1){renderSummary();}
  }
  function updateSubmitLabel(){
    if(!submit){return;}
    var kind=form.querySelector('[name="request_kind"]');
    submit.textContent=(kind&&kind.value==='order')?(submit.getAttribute('data-order-label')||'Bestellung senden'):(submit.getAttribute('data-request-label')||'Anfrage senden');
  }
  var requestKindSelect=form.querySelector('[name="request_kind"]');
  if(requestKindSelect){requestKindSelect.addEventListener('change',function(){updateSubmitLabel();updateRequestKindSpecificFields();if(current===pages.length-1){renderSummary();}});}
  function fieldValue(name){
    var el=form.querySelector('[name="'+String(name).replace(/"/g,'\\"')+'"]');
    if(!el){return '';}
    if(el.type==='checkbox'){return el.checked?'Ja':'Nein';}
    return String(el.value||'').trim();
  }
  function selectText(name){
    var el=form.querySelector('[name="'+String(name).replace(/"/g,'\\"')+'"]');
    if(!el){return '';}
    if(el.tagName&&el.tagName.toLowerCase()==='select'){
      var opt=el.options[el.selectedIndex];
      return opt?String(opt.textContent||'').trim():'';
    }
    return fieldValue(name);
  }
  function countryText(name){
    var code=fieldValue(name).toUpperCase();
    return code?(countryMap[code]||code):'';
  }
  function joinClean(parts, separator){
    return parts.map(function(v){return String(v||'').trim();}).filter(Boolean).join(separator||' ');
  }
  function address(street, zip, city, country){
    var line1=fieldValue(street);
    var line2=joinClean([fieldValue(zip), fieldValue(city)], ' ');
    var line3=countryText(country);
    return [line1,line2,line3].filter(Boolean).join('\n');
  }
  function timeWindow(prefix){
    var from=fieldValue(prefix+'_time_from');
    var to=fieldValue(prefix+'_time_to');
    var details=fieldValue(prefix+'_time_details');
    var range=(from&&to)?from+'-'+to:(from?'ab '+from:(to?'bis '+to:''));
    return joinClean([range, details], '\n');
  }
  function dateTime(dateName, prefix){
    return joinClean([fieldValue(dateName), timeWindow(prefix)], '\n');
  }
  function packageSummary(){
    return joinClean([fieldValue('package_count'), selectText('package_type')], ' x ');
  }
  function dimensionsSummary(){
    var dims=[];
    if(fieldValue('length_cm')){dims.push('L '+fieldValue('length_cm')+' cm');}
    if(fieldValue('width_cm')){dims.push('B '+fieldValue('width_cm')+' cm');}
    if(fieldValue('height_cm')){dims.push('H '+fieldValue('height_cm')+' cm');}
    return dims.join(' · ');
  }
  function fileSummary(){
    var input=form.querySelector('input[type="file"][name="attachments[]"]');
    if(!input||!input.files||!input.files.length){return '';}
    return Array.prototype.slice.call(input.files).map(function(file){return file.name;}).join('\n');
  }
  function addSummaryBox(grid, title, rows){
    var box=document.createElement('section');
    box.className='w-summary-box';
    var h=document.createElement('h3');
    h.textContent=title;
    box.appendChild(h);
    var dl=document.createElement('dl');
    rows.forEach(function(row){
      var value=String(row[1]||'').trim();
      if(!value){return;}
      var dt=document.createElement('dt');
      dt.textContent=row[0];
      var dd=document.createElement('dd');
      dd.textContent=value;
      dl.appendChild(dt);
      dl.appendChild(dd);
    });
    if(!dl.children.length){
      var empty=document.createElement('div');
      empty.className='w-request-note';
      empty.textContent='Keine Angaben';
      box.appendChild(empty);
    }else{
      box.appendChild(dl);
    }
    grid.appendChild(box);
  }
  function renderSummary(){
    var grid=document.getElementById('publicRequestSummaryGrid');
    if(!grid){return;}
    grid.innerHTML='';
    addSummaryBox(grid,'Kontakt',[
      ['Art',selectText('request_kind')],
      ['Firma',fieldValue('company_name')],
      ['Ansprechpartner',fieldValue('contact_name')],
      ['E-Mail',fieldValue('email')],
      ['Telefon',fieldValue('phone')]
    ]);
    addSummaryBox(grid,'Absender',[
      ['Leistung',selectText('service_type')],
      ['Firma / Standort',fieldValue('pickup_company')],
      ['Adresse',address('pickup_street','pickup_zip','pickup_city','pickup_country')],
      ['Termin',dateTime('pickup_date','pickup')],
      ['Ausstattung',selectText('pickup_equipment')]
    ]);
    addSummaryBox(grid,'Empfänger',[
      ['Empfängerart',selectText('delivery_customer_type')],
      ['Firma / Standort',fieldValue('delivery_company')],
      ['Telefon',fieldValue('delivery_phone')],
      ['Aviso',selectText('delivery_aviso_type')],
      ['Adresse',address('delivery_street','delivery_zip','delivery_city','delivery_country')],
      ['Termin',dateTime('delivery_date','delivery')],
      ['Ausstattung',selectText('delivery_equipment')]
    ]);
    addSummaryBox(grid,'Sendung',[
      ['Lademittel',packageSummary()],
      ['Gewicht',fieldValue('weight_kg')?fieldValue('weight_kg')+' kg':''],
      ['Stapelbar',selectText('stackable')],
      ['Gefahrgut',fieldValue('dangerous_goods')],
      ['Maße',dimensionsSummary()],
      ['Lademeter',fieldValue('loading_meter')],
      ['Volumen',fieldValue('volume_m3')?fieldValue('volume_m3')+' m³':''],
      ['Warenwert',fieldValue('goods_value')?fieldValue('goods_value')+' EUR':''],
      ['Ware',fieldValue('goods_description')]
    ]);
    var extraRows=[
      ['Bemerkung',fieldValue('notes')],
      ['Dateien',fileSummary()]
    ];
    if(isOrderRequest()){
      extraRows.push(['Dispositionsbestätigung',fieldValue('order_dispatch_confirmation')]);
    }else{
      extraRows.push(['Telefonkontakt gewünscht',fieldValue('phone_contact_requested')]);
    }
    addSummaryBox(grid,'Zusatzinfos',extraRows);
  }
  steps.forEach(function(s){
    s.addEventListener('click',function(){
      var target=parseInt(s.getAttribute('data-step-target')||'0',10);
      if(target<=current||validatePage(current)){current=target;render();clearError();}
    });
  });
  if(prev){prev.addEventListener('click',function(){current=Math.max(0,current-1);render();clearError();});}
  if(next){next.addEventListener('click',function(){if(!validatePage(current)){return;}current=Math.min(pages.length-1,current+1);render();});}
  function clearInteractedFieldError(event){
    var el=event.target;
    if(el&&el.getAttribute&&el.getAttribute('data-country-for')){el=document.getElementById(el.getAttribute('data-country-for'))||el;}
    clearFieldError(el);
    var page=event.target.closest?event.target.closest('.w-wizard-page'):null;
    if(page&&!page.querySelector('.w-field-error-message')){
      var pageIndex=pages.indexOf(page);
      if(pageIndex>=0&&steps[pageIndex]){steps[pageIndex].classList.remove('has-errors');}
      clearError();
    }
  }
  form.addEventListener('input',function(event){clearInteractedFieldError(event);if(current===pages.length-1){renderSummary();}});
  form.addEventListener('change',function(event){clearInteractedFieldError(event);if(current===pages.length-1){renderSummary();updateSubmitLabel();}});
  form.addEventListener('submit',function(ev){
    renderSummary();
    for(var i=0;i<pages.length;i++){
      if(!validatePage(i)){ev.preventDefault();current=i;render();return false;}
    }
  });
  function normCountry(v){return String(v||'').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim();}
  var countryMap=window.WENZEL_PUBLIC_COUNTRIES||{};
  function countryLabel(code){code=String(code||'').toUpperCase();return countryMap[code]||code;}
  function setCountry(name,code){
    code=String(code||'').toUpperCase();
    var hidden=form.querySelector('[name="'+String(name).replace(/"/g,'\\"')+'"]');
    if(!hidden){return;}
    hidden.value=code;
    var display=document.querySelector('[data-country-for="'+hidden.id+'"]');
    if(display){display.value=countryLabel(code);}
    clearFieldError(hidden);
  }
  function setNamedField(name,value){
    var el=form.querySelector('[name="'+String(name).replace(/"/g,'\\"')+'"]');
    if(el){
      el.value=String(value||'');
      if(el.hasAttribute('data-quarter-time-value')){el.dispatchEvent(new CustomEvent('quarter-time:set',{detail:{value:String(value||'')}}));}
    }
  }
  var publicPackageType=form.querySelector('[name="package_type"]');
  if(publicPackageType){
    publicPackageType.addEventListener('change',function(){
      var option=publicPackageType.options[publicPackageType.selectedIndex];
      if(!option){return;}
      if(option.dataset.lengthCm){setNamedField('length_cm',option.dataset.lengthCm);}
      if(option.dataset.widthCm){setNamedField('width_cm',option.dataset.widthCm);}
    });
  }
  var copyCustomerAddressToPickup=document.getElementById('copyCustomerAddressToPickup');
  if(copyCustomerAddressToPickup){
    copyCustomerAddressToPickup.addEventListener('click',function(){
      var addressSelect=document.getElementById('publicCustomerPickupAddress');
      var selectedAddress=addressSelect&&addressSelect.options.length?addressSelect.options[addressSelect.selectedIndex]:null;
      var company=selectedAddress?(selectedAddress.dataset.company||fieldValue('company_name')):fieldValue('company_name');
      var street=selectedAddress?(selectedAddress.dataset.street||''):fieldValue('street');
      var zip=selectedAddress?(selectedAddress.dataset.zip||''):fieldValue('zip');
      var city=selectedAddress?(selectedAddress.dataset.city||''):fieldValue('city');
      var country=selectedAddress?(selectedAddress.dataset.country||'AT'):(fieldValue('country_code')||'AT');
      var hasAddress=company||street||zip||city||country;
      if(!hasAddress){
        toast('Bitte zuerst die Kundendaten ausfüllen oder per UID/Kundencode laden.','warning','Kundenadresse');
        return;
      }
      setNamedField('pickup_company',company);
      setNamedField('pickup_street',street);
      setNamedField('pickup_zip',zip);
      setNamedField('pickup_city',city);
      setCountry('pickup_country',country);
      if(selectedAddress){setNamedField('pickup_time_from',selectedAddress.dataset.loadingFrom||'');setNamedField('pickup_time_to',selectedAddress.dataset.loadingTo||'');}
      toast('Kundenadresse wurde als Absender übernommen.','success','Absender');
    });
  }
  var customerDeliveryAddress=document.getElementById('publicCustomerDeliveryAddress');
  var copyCustomerAddressToDelivery=document.getElementById('copyCustomerAddressToDelivery');
  if(customerDeliveryAddress&&copyCustomerAddressToDelivery){
    copyCustomerAddressToDelivery.addEventListener('click',function(){
      var selectedAddress=customerDeliveryAddress.options[customerDeliveryAddress.selectedIndex];
      if(!selectedAddress){return;}
      setNamedField('delivery_company',selectedAddress.dataset.company||fieldValue('company_name'));
      setNamedField('delivery_street',selectedAddress.dataset.street||'');
      setNamedField('delivery_zip',selectedAddress.dataset.zip||'');
      setNamedField('delivery_city',selectedAddress.dataset.city||'');
      setCountry('delivery_country',selectedAddress.dataset.country||'AT');
      setNamedField('delivery_equipment',selectedAddress.dataset.equipment||'');
      setNamedField('delivery_time_from',selectedAddress.dataset.loadingFrom||'');
      setNamedField('delivery_time_to',selectedAddress.dataset.loadingTo||'');
      var deliveryType=form.querySelector('[name="delivery_customer_type"]');
      if(deliveryType){deliveryType.value='company';}
      toast('Kundenadresse wurde als Empfänger übernommen.','success','Empfänger');
    });
  }
  var deliveryCustomerType=form.querySelector('[name="delivery_customer_type"]');
  if(deliveryCustomerType){
    deliveryCustomerType.addEventListener('change',function(){
      updateDeliveryPhoneRequired();
      updateDeliveryAvisoRules();
      var deliveryEquipment=form.querySelector('[name="delivery_equipment"]');
      if(deliveryCustomerType.value==='private'&&deliveryEquipment){
        deliveryEquipment.value='tail_lift';
        toast('Für Privatkunden wurde Ladebordwand benötigt vorausgewählt.','primary','Empfänger');
      }
      if(current===pages.length-1){renderSummary();}
    });
    if(deliveryCustomerType.value==='private'){
      var initialDeliveryEquipment=form.querySelector('[name="delivery_equipment"]');
      if(initialDeliveryEquipment&&!initialDeliveryEquipment.value){initialDeliveryEquipment.value='tail_lift';}
    }
    updateDeliveryPhoneRequired();
    updateDeliveryAvisoRules();
  }
  ['pickup_date','delivery_date','delivery_aviso_type'].forEach(function(name){
    var el=form.querySelector('[name="'+name+'"]');
    if(!el){return;}
    el.addEventListener('change',function(){
      updateDeliveryAvisoRules();
      if(name==='delivery_aviso_type'&&el.value==='depot'){
        var transitError=avisoTransitError();
        if(transitError){showError(transitError);}
      }
      if(current===pages.length-1){renderSummary();}
    });
  });
  function initCountryLive(){
    [].slice.call(form.querySelectorAll('.w-country-live-input')).forEach(function(input){
      var hidden=document.getElementById(input.getAttribute('data-country-for')||'');
      var results=document.querySelector('[data-country-results="'+(hidden?hidden.id:'')+'"]');
      if(!hidden||!results){return;}
      var entries=Object.keys(countryMap).map(function(code){return {code:code,label:countryMap[code]};});
      function close(){results.innerHTML='';results.classList.remove('is-open');}
      function choose(code){hidden.value=String(code||'').toUpperCase();input.value=countryLabel(hidden.value);close();}
      function renderCountries(){
        var q=normCountry(input.value); results.innerHTML=''; results.classList.add('is-open'); var shown=0;
        entries.forEach(function(item){
          var hay=normCountry(item.code+' '+item.label);
          if(q&&hay.indexOf(q)===-1){return;}
          if(shown>=14){return;}
          var btn=document.createElement('button'); btn.type='button'; btn.className='w-country-live-result'; btn.textContent=item.label;
          btn.addEventListener('click',function(){choose(item.code);});
          results.appendChild(btn); shown++;
        });
        if(shown===0){var div=document.createElement('div');div.className='w-country-live-empty';div.textContent='Kein Land gefunden';results.appendChild(div);}
      }
      input.addEventListener('focus',renderCountries);
      input.addEventListener('input',function(){hidden.value='';renderCountries();});
      input.addEventListener('blur',function(){window.setTimeout(function(){
        if(hidden.value){return;}
        var q=normCountry(input.value);
        var exact=entries.find(function(item){return normCountry(item.code)===q||normCountry(item.label)===q||normCountry(item.label.replace(/\s*\([A-Z]{2}\)\s*$/,''))===q;});
        if(exact){choose(exact.code);} else if(!q){hidden.value='';} else {input.value='';}
      },160);});
    });
    document.addEventListener('click',function(ev){
      [].slice.call(document.querySelectorAll('.w-country-live-wrap')).forEach(function(box){if(!box.contains(ev.target)){var r=box.querySelector('.w-country-live-results');if(r){r.innerHTML='';r.classList.remove('is-open');}}});
    });
  }
  initCountryLive();
  render();
  var accessCodeInput=document.getElementById('publicCustomerAccessCode');
  var accessCodeLoad=document.getElementById('publicCustomerAccessLoad');
  var accessCodeReset=document.getElementById('publicCustomerAccessReset');
  if(accessCodeReset){accessCodeReset.addEventListener('click',function(){try{sessionStorage.setItem(wizardStepStorageKey,'0');}catch(e){}});}
  if(accessCodeInput&&accessCodeLoad){
    function loadCustomerAccess(){
      var code=String(accessCodeInput.value||'').trim();
      if(!code){toast('Bitte einen Kundencode eingeben.','warning','Kundencode');accessCodeInput.focus();return;}
      var base=(window.location.pathname.indexOf('/request')===0)?'/request':'/anfrage';
      window.location.href=base+'?code='+encodeURIComponent(code);
    }
    accessCodeLoad.addEventListener('click',loadCustomerAccess);
    accessCodeInput.addEventListener('keydown',function(ev){if(ev.key==='Enter'){ev.preventDefault();loadCustomerAccess();}});
  }
  var accessContactSelect=document.getElementById('req_customer_contact_id');
  if(accessContactSelect){
    accessContactSelect.addEventListener('change',function(){
      var opt=accessContactSelect.options[accessContactSelect.selectedIndex];
      if(!opt){return;}
      var nameField=form.querySelector('[name="contact_name"]');
      var emailField=form.querySelector('[name="email"]');
      var phoneField=form.querySelector('[name="phone"]');
      if(!opt.value){if(nameField){nameField.value='';}if(emailField){emailField.value='';}if(phoneField){phoneField.value='';}return;}
      if(nameField){nameField.value=opt.dataset.name||'';}
      if(emailField){emailField.value=opt.dataset.email||'';}
      if(phoneField){phoneField.value=opt.dataset.phone||'';}
    });
  }
  var vatBtn=document.getElementById('publicVatCheckBtn');
  var vatInput=document.getElementById('req_uid_number');
  var vatResult=document.getElementById('publicVatResult');
  function setField(name,val){
    if((name==='country_code'||name==='pickup_country'||name==='delivery_country')&&val){setCountry(name,val);return;}
    var el=form.querySelector('[name="'+String(name).replace(/"/g,'\\"')+'"]');
    if(el&&val){el.value=val;}
  }
  if(vatBtn&&vatInput&&vatResult){
    vatBtn.addEventListener('click',function(){
      var uid=String(vatInput.value||'').trim();
      if(!uid){
        vatResult.className='w-vat-result is-error';
        vatResult.textContent='Bitte zuerst eine UID-Nummer eingeben.';
        toast('Bitte zuerst eine UID-Nummer eingeben.','warning','Firmendaten laden');
        return;
      }
      vatBtn.disabled=true;
      vatBtn.textContent='Lade Firmendaten …';
      var body=new URLSearchParams();
      body.set('uid_number',uid);
      body.set('country_code',(form.querySelector('[name="country_code"]')||{}).value||'AT');
      var csrfEl=form.querySelector('[name="_csrf"]');
      if(csrfEl&&csrfEl.value){body.set('_csrf',csrfEl.value);}
      var base=(window.location.pathname.indexOf('/request')===0)?'/request':'/anfrage';
      fetch(base+'/uid-check',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:body.toString()})
        .then(function(r){return r.text().then(function(text){
          var raw=String(text||'').trim();
          var data=null;
          try{data=JSON.parse(raw);}catch(e){
            var start=raw.indexOf('{'), end=raw.lastIndexOf('}');
            if(start>=0&&end>start){
              try{data=JSON.parse(raw.slice(start,end+1));}catch(e2){}
            }
            if(!data){
              throw new Error('Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.');
            }
          }
          if(!r.ok && data && !data.message){data.message='Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.';}
          return data;
        });})
        .then(function(data){
          if(!data.ok||!data.valid){
            var msg=data.message||'Zur UID wurden keine gültigen Firmendaten gefunden.';
            vatResult.className='w-vat-result is-error';
            vatResult.textContent=msg;
            toast(msg,'warning','Firmendaten laden');
            return;
          }
          var fd=data.form_data||{};
          var companyDataAvailable=data.company_data_available===true||fd.company_data_available===true;
          setField('country_code',fd.country_code);
          setField('uid_number',fd.uid_number);
          if(companyDataAvailable){
            setField('company_name',fd.company_name);
            setField('street',fd.street);
            setField('zip',fd.zip);
            setField('city',fd.city);
          }
          vatResult.className='w-vat-result is-ok';
          if(companyDataAvailable){
            vatResult.innerHTML='<strong>UID gültig – verfügbare Firmendaten übernommen.</strong><br>'+(data.name||'')+'<br>'+String(data.address||'').replace(/\n/g,'<br>')+'<br><span>Bitte Ansprechpartner, E-Mail und Telefon ergänzen.</span>';
            toast('UID geprüft und verfügbare Firmendaten übernommen.','success','Firmendaten geladen');
          }else{
            vatResult.innerHTML='<strong>UID laut VIES gültig.</strong><br><span>Name und Adresse werden vom zuständigen Mitgliedstaat nicht über VIES bereitgestellt. Bitte Firmendaten manuell eingeben.</span>';
            toast('UID gültig; VIES stellt keine Firmenstammdaten bereit.','warning','UID geprüft');
          }
        })
        .catch(function(err){
          var msg=(err&&err.message)?err.message:'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.';
          vatResult.className='w-vat-result is-error';
          vatResult.textContent='Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.';
          toast(msg,'danger','Firmendaten laden');
        })
        .finally(function(){vatBtn.disabled=false;vatBtn.textContent='Firmendaten laden';});
    });
  }
})();
</script>
HTML;
    $renderPublicEnd(); exit;

};
