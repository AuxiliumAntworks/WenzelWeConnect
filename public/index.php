<?php
// Secure default even if bootstrap/environment loading itself fails. APP_DEBUG
// is applied explicitly once Env is available below.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

use App\Core\Env;
use App\Core\ErrorDisplay;
use App\Core\SecurityHeaders;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\RevenueModule;
use App\Admin\SuperadminDataDashboard;
use App\Pdf\SimplePdf;
use App\External\MssqlContacts;
use App\Services\RouteDistanceService;
use App\Services\RevenueService;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\ContactDataCompletionService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\EuropeanHolidayService;
use App\Services\TrustedNetworkService;
use App\Services\BrowserTestAccessService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Http\Router;
use App\Views\ViewRenderer;
use App\Help\HelpService;

require __DIR__ . '/../app/bootstrap.php';
Env::load(__DIR__ . '/../.env');
ErrorDisplay::configureFromEnvironment();
SecurityHeaders::send();

// Einheitliche Anwendungszeitzone: sämtliche lokalen Geschäftszeiten werden
// unabhängig von PHP-FPM-, CLI- oder Hosting-Standardeinstellungen in Wien geführt.
$appTimezone = trim((string)Env::get('APP_TIMEZONE', 'Europe/Vienna')) ?: 'Europe/Vienna';
try {
    new DateTimeZone($appTimezone);
} catch (Throwable) {
    $appTimezone = 'Europe/Vienna';
}
date_default_timezone_set($appTimezone);
if (!defined('WENZEL_APP_TIMEZONE')) {
    define('WENZEL_APP_TIMEZONE', $appTimezone);
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
$__wenzel_request_started = microtime(true);
verify_csrf();

// Kompatibilitaets-Alias: einige Admin-POST-Handler pruefen CSRF explizit mit csrf_check().
// Die globale Funktion heisst in diesem Projekt verify_csrf(); ohne Alias endet ein POST
// vor der eigentlichen Speicherlogik mit Fatal Error / HTTP 500.
if (!function_exists('csrf_check')) {
    function csrf_check(): void {
        verify_csrf();
    }
}

if (!function_exists('wenzel_display_text')) {
    function wenzel_display_text(?string $value): string
    {
        return html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('wenzel_truncated_tooltip_html')) {
    function wenzel_truncated_tooltip_html(?string $value, int $limit = 30, string $fallback = '—'): string
    {
        $text = trim(wenzel_display_text($value));
        if ($text === '') {
            return e($fallback);
        }

        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return e($text);
        }

        $short = mb_substr($text, 0, max(1, $limit - 1), 'UTF-8') . '…';
        return '<span title="' . e($text) . '" uk-tooltip>' . e($short) . '</span>';
    }
}

if (!function_exists('wenzel_last_response_headers')) {
    function wenzel_last_response_headers(): array
    {
        if (function_exists('http_get_last_response_headers')) {
            $headers = http_get_last_response_headers();
            return is_array($headers) ? $headers : [];
        }

        return [];
    }
}

// WENZEL_BUILD:v1414_hmrc_uk_vat_checks
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// v1433: Admin-Routen werden intern ohne abschließenden Slash verarbeitet.
// Dadurch funktionieren z. B. /admin/offers/pdf/?id=41 und /admin/offers/pdf?id=41 identisch.
if ($path !== '/') { $path = rtrim($path, '/'); }
if (in_array($path, ['/index.php', '/public/index.php'], true)) {
    $path = '/';
} elseif (in_array($path, ['/admin/index.php', '/public/admin/index.php'], true)) {
    $path = '/admin';
}

// v1228: eindeutiger Deploy-/Build-Marker fuer Fehleranalyse auf Plesk/fcgid.
if (!defined('WENZEL_BUILD_ID')) {
    define('WENZEL_BUILD_ID', 'v1447_admin_csrf_session_recovery');
}
if (!headers_sent()) {
    header('X-Wenzel-Build: ' . WENZEL_BUILD_ID);
}

if (!function_exists('wenzel_render_static_500_page')) {
    function wenzel_render_static_500_page(): void
    {
        $candidates = [
            dirname(__DIR__, 2) . '/_error/500.html',
            dirname(__DIR__, 2) . '/_error/internal_server_error.html',
            dirname(__DIR__) . '/_error/500.html',
            dirname(__DIR__, 2) . '/error_docs/500.html',
            dirname(__DIR__, 2) . '/error_docs/internal_server_error.html',
            dirname(__DIR__) . '/error_docs/500.html',
            __DIR__ . '/errors/500.html',
        ];
        foreach ($candidates as $file) {
            if (is_file($file)) {
                readfile($file);
                return;
            }
        }
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fehler 500</title></head><body><h1>Fehler 500</h1><p>Diese Seite konnte nicht geladen werden.</p></body></html>';
    }
}

register_shutdown_function(static function () use ($path): void {
    $error = error_get_last();
    if (!$error || !in_array((int)($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
        return;
    }
    // JSON-Endpunkte sollen keine HTML-Fehlerseite erhalten.
    if (in_array($path, ['/anfrage/uid-check', '/request/uid-check'], true) || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        return;
    }
    error_log('HTTP 500 fatal: ' . ($error['message'] ?? 'Unbekannter Fehler') . ' in ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? ''));
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
    }
    wenzel_render_static_500_page();
});

// SEO-Schutz für die geschlossene Angebotsanwendung. Standardmäßig aktiv.
$seoNoindexNofollow = true;
try {
    $seoSettings = Layout::settings();
    $seoNoindexNofollow = (($seoSettings['seo_noindex_nofollow'] ?? '1') === '1');
} catch (Throwable) {
    $seoNoindexNofollow = true;
}
if ($seoNoindexNofollow) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
}
// Filterzustände müssen vor dem Phase-3-Router verarbeitet werden. Gematchte
// Controller-Routen beenden die Anfrage direkt und würden die weiter unten
// stehende Legacy-Verarbeitung sonst nicht mehr erreichen.
wenzel_admin_filter_memory_handle($path);

// Phase 3: Neue Routen koennen zentral in app/Http/routes.php registriert
// werden. Nicht gematchte Pfade laufen weiter durch die Legacy-Logik darunter.
$phase3RoutesFile = dirname(__DIR__).'/app/Http/routes.php';
if (is_file($phase3RoutesFile)) {
    $phase3Router = require $phase3RoutesFile;
    if ($phase3Router instanceof Router && $phase3Router->dispatch((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path)) {
        exit;
    }
}

/** v1342: Unternehmensbezogener Zugangscode für das öffentliche Anfrageformular. */

/**
 * Liefert ein Lead-Datum in der verbindlichen Anwendungszeitzone.
 *
 * Outlook-E-Mails wurden bis v1332 durch die Hosting-Standardzeitzone teilweise
 * als UTC-Uhrzeit ohne Zeitzoneninformation gespeichert. Neue Importe tragen
 * datetime_schema_version=2 und sind bereits als Europe/Vienna normalisiert.
 */

/**
 * Erstellt eine einzelne PDF mit Leadbericht und allen gespeicherten Dokumenten.
 * PDF-Dokumente werden als Seiten angefügt; sämtliche Originaldateien werden
 * zusätzlich als eingebettete Dateien in die Ergebnis-PDF aufgenommen.
 */

function wenzel_offer_delete_related_table(PDO $pdo, string $table, int $offerId): int
{
    if ($offerId <= 0 || !db_table_exists($pdo, $table)) { return 0; }
    $cols = db_table_columns($pdo, $table);
    if (!isset($cols['offer_id'])) { return 0; }
    $safeTable = str_replace('`', '``', $table);
    $stmt = $pdo->prepare('DELETE FROM `' . $safeTable . '` WHERE offer_id=:offer_id');
    $stmt->execute([':offer_id' => $offerId]);
    return (int)$stmt->rowCount();
}

function wenzel_offer_delete_collect_document_files(PDO $pdo, int $offerId): array
{
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_documents')) { return []; }
    $cols = db_table_columns($pdo, 'offer_documents');
    if (!isset($cols['offer_id'], $cols['file_path'])) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT id, file_name, file_path FROM offer_documents WHERE offer_id=:offer_id');
        $stmt->execute([':offer_id' => $offerId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable) {
        return [];
    }
}

function wenzel_offer_delete_unlink_files(array $files): int
{
    $deleted = 0;
    $root = realpath(__DIR__ . '/..');
    if (!$root) { return 0; }
    foreach ($files as $fileRow) {
        $rawPath = trim((string)($fileRow['file_path'] ?? ''));
        if ($rawPath === '') { continue; }
        $candidate = $rawPath;
        if ($candidate[0] !== '/') { $candidate = __DIR__ . '/../' . ltrim($candidate, '/'); }
        $real = realpath($candidate);
        if (!$real || !is_file($real)) { continue; }
        if (strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) { continue; }
        try {
            if (@unlink($real)) { $deleted++; }
        } catch (Throwable) {}
    }
    return $deleted;
}

function wenzel_offer_delete(PDO $pdo, int $offerId, int $deletedBy = 0): array
{
    if ($offerId <= 0) { throw new RuntimeException('Keine gültige Angebots-ID übergeben.'); }
    if (!db_table_exists($pdo, 'offers')) { throw new RuntimeException('Angebotstabelle ist nicht vorhanden.'); }

    $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
    $stmt->execute([':id' => $offerId]);
    $offer = $stmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

    $documentFiles = wenzel_offer_delete_collect_document_files($pdo, $offerId);
    $stats = [
        'offer_id' => $offerId,
        'offer_number' => (string)($offer['offer_number'] ?? ''),
        'documents' => count($documentFiles),
        'files_deleted' => 0,
        'tables' => [],
    ];

    $pdo->beginTransaction();
    try {
        if (db_table_exists($pdo, 'leads')) {
            $leadCols = db_table_columns($pdo, 'leads');
            if (isset($leadCols['offer_id'])) {
                $st = $pdo->prepare('UPDATE leads SET offer_id=NULL WHERE offer_id=:offer_id');
                $st->execute([':offer_id' => $offerId]);
                $stats['tables']['leads_unlinked'] = (int)$st->rowCount();
            }
        }

        if (db_table_exists($pdo, 'spot_price_requests')) {
            $spotCols = db_table_columns($pdo, 'spot_price_requests');
            if (isset($spotCols['offer_id'])) {
                try {
                    $set = ['offer_id=NULL'];
                    if (isset($spotCols['block_instance_id'])) { $set[] = 'block_instance_id=NULL'; }
                    $st = $pdo->prepare('UPDATE spot_price_requests SET ' . implode(', ', $set) . ' WHERE offer_id=:offer_id');
                    $st->execute([':offer_id' => $offerId]);
                    $stats['tables']['spot_price_requests_unlinked'] = (int)$st->rowCount();
                } catch (Throwable $e) {
                    $stats['tables']['spot_price_requests_unlink_error'] = $e->getMessage();
                }
            }
        }

        foreach ([
            'offer_notes',
            'offer_approval_log',
            'offer_public_pdf_access_log',
            'offer_customer_actions',
            'offer_mail_log',
            'offer_freight_tariff_lines',
            'offer_customer_contacts',
            'offer_contact_assignments',
            'offer_locations',
            'offer_block_instances',
            'offer_items',
            'offer_sections',
            'offer_documents',
        ] as $table) {
            $deleted = wenzel_offer_delete_related_table($pdo, $table, $offerId);
            if ($deleted > 0) { $stats['tables'][$table] = $deleted; }
        }

        $delete = $pdo->prepare('DELETE FROM offers WHERE id=:id LIMIT 1');
        $delete->execute([':id' => $offerId]);
        if ((int)$delete->rowCount() !== 1) { throw new RuntimeException('Angebot konnte nicht gelöscht werden.'); }

        try {
            Audit::log('offer.deleted', $deletedBy ?: null, 'offer', (string)$offerId, [
                'offer_number' => (string)($offer['offer_number'] ?? ''),
                'customer_id' => (int)($offer['customer_id'] ?? 0),
                'stats' => $stats,
            ]);
        } catch (Throwable $e) {}

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }

    $stats['files_deleted'] = wenzel_offer_delete_unlink_files($documentFiles);
    return $stats;
}

// v399: Audit sofort am Request-Beginn starten.
// Wichtig: Der Vorher-Stand muss VOR der eigentlichen Speicherlogik gelesen werden.
// Die finale Vorher/Nachher-Protokollierung erfolgt danach automatisch im Shutdown-Hook von Audit.
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_SESSION['user_id'])) {
        \App\Core\Audit::request((int)$_SESSION['user_id']);
    }
} catch (Throwable $e) { error_log('Audit start failed: '.$e->getMessage()); }

function db_table_columns(PDO $pdo, string $table, bool $refresh = false): array {
    static $cache = [];
    if (!$refresh && isset($cache[$table])) { return $cache[$table]; }
    $safeTable = str_replace('`', '``', $table);
    $cols = [];
    try {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '`');
        if ($stmt) {
            foreach ($stmt->fetchAll() as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $cols[$name] = true; }
            }
        }
    } catch (Throwable) {}
    return $cache[$table] = $cols;
}

function db_table_exists(PDO $pdo, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) { return $cache[$table]; }
    $safeTable = str_replace('`', '``', $table);
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
        return $cache[$table] = ($stmt && (bool)$stmt->fetchColumn());
    } catch (Throwable) {
        return $cache[$table] = false;
    }
}

/**
 * Zentrale Adresstypen für Kunden- und Standortadressen.
 * v1334: Niederlassungen werden getrennt von Lagerstandorten geführt.
 */

/**
 * Stellt sicher, dass bestehende Installationen den Adresstyp `branch` speichern können.
 * Die Migration 156 ist der reguläre Deploy-Weg; die Laufzeitprüfung verhindert jedoch
 * einen Fehler, wenn der Anwendungscode vor der Migration ausgerollt wird.
 */

/** Für Angebote auswählbare Niederlassungen eines Unternehmens. */

/** Überschreibt die Empfängeranschrift eines Angebots mit seiner Niederlassung. */

/**
 * Shipping.net-Nummern werden je konkreter interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */

/**
 * Translogica-Nummern werden wie die Shipping.net-Nummern je interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */

/**
 * v1332: Gesellschaftsbeziehungen als schlanke Parent-Child-Hierarchie.
 * Gespeichert wird nur die direkte Muttergesellschaft. Alle weiteren Beziehungen
 * (Schwester, Enkel, Konzernobergesellschaft usw.) werden daraus abgeleitet.
 */

/** Liefert eine verständliche Fehlermeldung oder null bei gültiger Zuordnung. */

/**
 * Lädt Untergesellschaften ebenenweise. Dadurch entsteht höchstens eine Abfrage
 * pro Hierarchieebene statt einer Abfrage pro Gesellschaft.
 */

/** Ermittelt ausschließlich die Bereiche der ausgewählten Disponenten. */

/**
 * Liefert je Bereichsleiter alle Bereiche, die durch die gewählten Disponenten
 * benötigt werden. Ein Bereichsleiter kommt im Ergebnis genau einmal vor.
 */

/**
 * Liefert die zentral je Abteilung konfigurierte Auftragsmail zu den gewählten
 * Disponenten. Die Adresse wird bewusst live aus den Ansprechpartner-Einstellungen
 * gelesen und nicht als manuelle Angebotszuordnung gepflegt.
 */

/**
 * Liefert den Wenzel-Kontakt des angemeldeten Benutzers nur dann, wenn dieser
 * Kontakt aktiv und tatsächlich als Innendienst klassifiziert ist.
 */

/** Prüft die fachliche Rolle des angemeldeten Benutzers für die Ansprechpartner-Vorbelegung. */

/** Liefert den aktiven Außendienst-Kontakt des angemeldeten Außendienst-Benutzers. */

/**
 * Belegt den Innendienst genau einmal beim erstmaligen Aufbau eines
 * Tagespreisangebots. Bestehende Zuordnungen werden niemals überschrieben.
 */

function db_has_column(PDO $pdo, string $table, string $column): bool {
    $cols = db_table_columns($pdo, $table);
    return isset($cols[$column]);
}

function db_existing_order_by(PDO $pdo, string $table, array $parts): string {
    $cols = db_table_columns($pdo, $table);
    $safe = [];
    foreach ($parts as $part) {
        $col = preg_split('/\s+/', trim((string)$part))[0] ?? '';
        $col = trim($col, '`');
        if ($col !== '' && isset($cols[$col])) { $safe[] = $part; }
    }
    return $safe ? (' ORDER BY ' . implode(', ', $safe)) : '';
}

function app_settings(): array { return Layout::settings(); }
function val(array $row, string $key, mixed $default = ''): mixed { return $row[$key] ?? $default; }
function checked(bool $state): string { return $state ? ' checked' : ''; }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function current_user_id(): ?int { return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null; }

function current_user_is_admin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    if ($uid <= 0) { return false; }
    try {
        if (method_exists(Auth::class, 'viewAsRoleId') && Auth::viewAsRoleId()) {
            $role = Auth::viewAsRole();
            $code = strtolower((string)($role['code'] ?? ''));
            $name = strtolower((string)($role['name'] ?? ''));
            return in_array($code, ['admin','superadmin','sysadmin'], true) || in_array($name, ['admin','superadmin','sysadmin'], true);
        }
        if (Auth::isSuperadmin($uid)) { return true; }
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code) IN ("admin","superadmin","sysadmin") OR LOWER(r.name) IN ("admin","superadmin","sysadmin")) LIMIT 1');
        $stmt->execute([':uid'=>$uid]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function current_user_is_superadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSuperadmin($uid);
}

function current_user_is_sysadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSysadmin($uid);
}

function offer_block_soft_delete_supported(PDO $pdo): bool {
    return db_table_exists($pdo, 'offer_blocks') && db_column_exists('offer_blocks', 'deleted_at');
}

function offer_block_is_deleted(array $block): bool {
    return array_key_exists('deleted_at', $block) && !empty($block['deleted_at']);
}

function view_header(string $title = 'Wenzel Kalkulation'): void { Layout::htmlStart($title); }
function view_footer(): void { Layout::htmlEnd(); }
function login_logo_style(): string {
    $settings = Layout::settings();
    $h = (int)($settings['login_logo_height'] ?? 92);
    if ($h < 40 || $h > 260) { $h = 92; }
    $w = max(180, min(620, $h * 4));
    return 'height:'.$h.'px !important;width:auto !important;max-width:min(52vw,620px) !important;max-height:none !important;object-fit:contain;object-position:left center;display:block;flex:0 0 auto;';
}
function admin_nav(): void { Layout::nav(Auth::user()); }
function page_start(string $title, string $subtitle = ''): void { Layout::pageStart($title, $subtitle, Auth::user()); }
function page_back_action(string $href, string $label = 'Zurück'): void {
    $existing = trim((string)($GLOBALS['wenzel_page_header_aside_html'] ?? ''));
    $button = Ui::button($label, $href, 'secondary', 'arrow-left', ['class'=>'wc-page-header__back']);
    $GLOBALS['wenzel_page_header_aside_html'] = trim($button.' '.$existing);
}

function wenzel_admin_pagination_state(int $total, int $defaultPerPage = 25): array {
    $allowed = [25, 50, 100];
    $perPage = (int)($_GET['per_page'] ?? $defaultPerPage);
    if (!in_array($perPage, $allowed, true)) { $perPage = $defaultPerPage; }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $pages = max(1, (int)ceil(max(0, $total) / max(1, $perPage)));
    if ($page > $pages) { $page = $pages; }
    $offset = ($page - 1) * $perPage;
    return ['total'=>$total,'per_page'=>$perPage,'page'=>$page,'pages'=>$pages,'offset'=>$offset,'allowed'=>$allowed];
}
function wenzel_admin_query_url(array $overrides = []): string {
    $base = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '/admin';
    $query = $_GET;
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') { unset($query[$key]); }
        else { $query[$key] = (string)$value; }
    }
    $qs = http_build_query($query);
    return $base . ($qs !== '' ? ('?' . $qs) : '');
}
function wenzel_admin_server_live_search_script(string $inputId, int $delayMs = 450): string {
    $inputJson = json_encode($inputId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $delay = max(150, min(1500, $delayMs));
    return '<script>(function(){var input=document.getElementById('.$inputJson.');if(!input||!input.form)return;var form=input.form,timer=null,last=input.value||"",composing=false;function submitNow(){if(composing)return;window.clearTimeout(timer);var page=form.querySelector("input[name=page]");if(page)page.value="1";if((input.value||"")===last)return;last=input.value||"";if(form.requestSubmit)form.requestSubmit();else form.submit();}input.addEventListener("compositionstart",function(){composing=true;});input.addEventListener("compositionend",function(){composing=false;window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("input",function(){window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("keydown",function(ev){if(ev.key==="Enter"){ev.preventDefault();submitNow();}});})();</script>';
}
function wenzel_admin_pagination_controls(array $state): string {
    static $instance = 0;
    $instance++;
    $total = (int)($state['total'] ?? 0);
    $perPage = (int)($state['per_page'] ?? 25);
    $page = (int)($state['page'] ?? 1);
    $pages = (int)($state['pages'] ?? 1);
    $offset = (int)($state['offset'] ?? 0);
    $from = $total > 0 ? $offset + 1 : 0;
    $to = min($total, $offset + $perPage);
    $hidden = '';
    foreach ($_GET as $key => $value) {
        if (in_array((string)$key, ['page','per_page'], true)) { continue; }
        if (is_array($value)) { continue; }
        $hidden .= '<input type="hidden" name="'.e((string)$key).'" value="'.e((string)$value).'">';
    }
    $paginationSelectId = 'wc-pagination-size-' . $instance;
    $size = '<form method="get" class="w-pagination-size wc-pagination__size">'.$hidden.'<input type="hidden" name="page" value="1"><label for="'.e($paginationSelectId).'">Einträge pro Seite</label><select class="uk-select uk-form-small wc-pagination__select" id="'.e($paginationSelectId).'" name="per_page" onchange="this.form.submit()">';
    foreach (($state['allowed'] ?? [25,50,100]) as $option) {
        $size .= '<option value="'.(int)$option.'"'.selected((string)$perPage,(string)$option).'>'.(int)$option.'</option>';
    }
    $size .= '</select></form>';
    $links = '<nav class="w-pagination-links wc-pagination__links" aria-label="Seitennavigation">';
    $links .= $page > 1
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(wenzel_admin_query_url(['page'=>$page-1,'per_page'=>$perPage])).'" rel="prev"><span aria-hidden="true">‹</span><span>Zurück</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span aria-hidden="true">‹</span><span>Zurück</span></span>';
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    if ($start > 1) {
        $links .= '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>1,'per_page'=>$perPage])).'" aria-label="Seite 1">1</a>';
        if ($start > 2) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
    }
    for ($i=$start; $i<=$end; $i++) {
        $links .= $i === $page
            ? '<span class="wc-pagination__link is-active" aria-current="page" aria-label="Seite '.(int)$i.'">'.(int)$i.'</span>'
            : '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>$i,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$i.'">'.(int)$i.'</a>';
    }
    if ($end < $pages) {
        if ($end < $pages-1) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
        $links .= '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>$pages,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$pages.'">'.(int)$pages.'</a>';
    }
    $links .= $page < $pages
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(wenzel_admin_query_url(['page'=>$page+1,'per_page'=>$perPage])).'" rel="next"><span>Weiter</span><span aria-hidden="true">›</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span>Weiter</span><span aria-hidden="true">›</span></span>';
    $links .= '</nav>';
    return '<div class="w-paginationbar wc-pagination"><div class="w-pagination-meta wc-pagination__meta" aria-live="polite">'.(int)$from.'–'.(int)$to.' von '.(int)$total.'</div>'.$size.$links.'</div>';
}

/**
 * Zentrale Filterzustände für Admin-Übersichten.
 *
 * Filter, Sortierung und Pagination werden in der serverseitigen Session je
 * Listenroute gespeichert. Dadurch bleiben sie auch nach Detailansicht,
 * Bearbeitung oder einer POST-Weiterleitung erhalten. Ein bewusster Reset
 * erfolgt über ?_filter_reset=1.
 */
function wenzel_admin_filter_memory_routes(): array
{
    $common = ['q','search','status','type','scope','page','per_page','sort','direction','initial','month','year','from','to'];
    $routes = [
        '/admin/customers' => ['q','status','initial','sort','direction','revenue_only','page','per_page'],
        '/admin/customer-contacts' => ['q','status','customer_id','page','per_page','sort','direction'],
        '/admin/customer-addresses' => ['q','type','customer_id','page','per_page','sort','direction'],
        '/admin/leads' => ['q','type','status','completion','responsible_user_id','scope','customer_id','offer_id','page','per_page'],
        '/admin/leads/calendar' => ['month','type','status','responsible_user_id','scope'],
        '/admin/leads/mail-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','page'],
        '/admin/leads/outlook-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','status','page'],
        '/admin/offers' => ['q','status','scope','offer_company_id','page','per_page','sort','direction'],
        '/admin/offers/cooperations' => ['q','customer_id','page','per_page'],
        '/admin/offers/trash' => ['q','status','page','per_page','sort','direction'],
        '/admin/offers/price-requests' => ['q','status','type','scope','customer_id','offer_id','page','per_page'],
        '/admin/tenders' => ['q','status','priority','owner_user_id','customer_id','page','per_page','sort','direction'],
        '/admin/users' => ['q','status','role','page','per_page','sort','direction'],
        '/admin/roles' => ['q','status','page','per_page'],
        '/admin/revenue' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/overview' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/bookings' => ['period','from','to','source','customer_id','group_customer_id','external_address_id','team','dispatcher','q','unmatched','warnings','import_file_id','page','per_page'],
        '/admin/revenue/mappings' => ['source','q','page','per_page'],
        '/admin/revenue/customer-mappings' => ['customer_id','source','q','page','per_page'],
        '/admin/revenue/imports' => ['status','source','q','page','per_page'],
        '/admin/revenue/profiles' => ['source','status','q','page','per_page'],
        '/admin/offers/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/settings/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/offers/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/settings/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/offers/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/service-categories' => ['edit','error','saved'],
        '/admin/settings/freight-costs' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/settings/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/offers/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/zone-models' => ['country','q','status','page','per_page'],
        '/admin/settings/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/offers/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/settings/logging' => ['q','action','entity','date_from','date_to','before_id','per_page'],
    ];

    foreach ($routes as $route => $params) {
        $routes[$route] = array_values(array_unique(array_merge($common, $params)));
    }
    return $routes;
}

function wenzel_admin_filter_memory_sanitize(mixed $value): string|array|null
{
    if (is_array($value)) {
        $result = [];
        foreach (array_slice($value, 0, 50, true) as $key => $item) {
            if (is_array($item)) { continue; }
            $clean = trim((string)$item);
            if ($clean === '') { continue; }
            $result[(string)$key] = function_exists('mb_substr') ? mb_substr($clean, 0, 500) : substr($clean, 0, 500);
        }
        return $result ?: null;
    }
    if (is_object($value) || is_resource($value)) { return null; }
    $clean = trim((string)$value);
    if ($clean === '') { return null; }
    return function_exists('mb_substr') ? mb_substr($clean, 0, 1000) : substr($clean, 0, 1000);
}

/**
 * Die Angebotsübersicht besitzt fachlich getrennte Ansichten. Deren Filter
 * dürfen sich beim Wechsel zwischen „Alle“, „Meine“ und „Freigaben“ nicht
 * gegenseitig überschreiben.
 */
function wenzel_admin_filter_memory_storage_key(string $path, array $query): string
{
    if ($path !== '/admin/offers') { return $path; }

    $scope = trim(is_scalar($query['scope'] ?? null) ? (string)$query['scope'] : '');
    if (!in_array($scope, ['mine', 'approvals'], true)) { $scope = 'all'; }
    return $path.'|scope='.$scope;
}

/**
 * Liefert ausschließlich einen internen, bereinigten Rücksprung auf eine
 * freigegebene Admin-Liste. Ohne explizite URL wird der letzte Filterzustand
 * der Liste aus der Session verwendet.
 */
function wenzel_admin_list_return_url(mixed $candidate, array $allowedPaths, string $fallback): string
{
    $normalizePath = static function (string $path): string {
        $path = rtrim($path, '/');
        return $path === '' ? '/' : $path;
    };
    $allowedPaths = array_values(array_unique(array_map($normalizePath, $allowedPaths)));
    $fallback = $normalizePath($fallback);
    if (!in_array($fallback, $allowedPaths, true)) {
        $fallback = $allowedPaths[0] ?? '/admin';
    }

    $routes = wenzel_admin_filter_memory_routes();
    $raw = trim(is_scalar($candidate) ? (string)$candidate : '');
    $parts = $raw !== '' ? parse_url($raw) : false;
    $path = is_array($parts) ? $normalizePath((string)($parts['path'] ?? '')) : '';
    $isInternal = is_array($parts)
        && !isset($parts['scheme'])
        && !isset($parts['host'])
        && !isset($parts['user'])
        && !isset($parts['pass'])
        && in_array($path, $allowedPaths, true)
        && isset($routes[$path]);

    $query = [];
    if ($isInternal) {
        parse_str((string)($parts['query'] ?? ''), $query);
    } else {
        $path = $fallback;
        $memory = is_array($_SESSION['admin_filter_memory'] ?? null) ? $_SESSION['admin_filter_memory'] : [];
        $stored = $memory[$path] ?? [];
        if ($path === '/admin/offers') {
            $offerStates = array_filter(
                $memory,
                static fn(mixed $state, mixed $key): bool => is_string($key)
                    && str_starts_with($key, '/admin/offers|scope=')
                    && is_array($state),
                ARRAY_FILTER_USE_BOTH
            );
            if ($offerStates) {
                uasort($offerStates, static fn(array $a, array $b): int => ((int)($b['saved_at'] ?? 0)) <=> ((int)($a['saved_at'] ?? 0)));
                $stored = reset($offerStates) ?: $stored;
            }
        }
        $query = is_array($stored['query'] ?? null) ? $stored['query'] : [];
    }

    $allowed = array_flip($routes[$path] ?? []);
    $cleanQuery = [];
    foreach ($query as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $cleanQuery[(string)$key] = $clean; }
    }
    return $path.($cleanQuery ? '?'.http_build_query($cleanQuery) : '');
}

function wenzel_admin_url_with_query(string $url, array $query): string
{
    $clean = [];
    foreach ($query as $key => $value) {
        $sanitized = wenzel_admin_filter_memory_sanitize($value);
        if ($sanitized !== null) { $clean[(string)$key] = $sanitized; }
    }
    if (!$clean) { return $url; }
    return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($clean);
}

function wenzel_admin_filter_memory_handle(string $path): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { return; }
    $normalized = rtrim($path, '/');
    if ($normalized === '') { $normalized = '/'; }
    $routes = wenzel_admin_filter_memory_routes();
    if (!isset($routes[$normalized])) { return; }

    $GLOBALS['wenzel_admin_filter_memory_route'] = $normalized;
    $allowed = array_flip($routes[$normalized]);
    $storeKey = 'admin_filter_memory';
    if (!isset($_SESSION[$storeKey]) || !is_array($_SESSION[$storeKey])) {
        $_SESSION[$storeKey] = [];
    }
    $memoryKey = wenzel_admin_filter_memory_storage_key($normalized, $_GET);

    if (isset($_GET['_filter_reset'])) {
        unset($_SESSION[$storeKey][$memoryKey]);
        $remaining = [];
        foreach ($_GET as $key => $value) {
            if ($key === '_filter_reset' || !isset($allowed[(string)$key])) { continue; }
            $clean = wenzel_admin_filter_memory_sanitize($value);
            if ($clean !== null) { $remaining[(string)$key] = $clean; }
        }
        if ($normalized === '/admin/offers' && !isset($remaining['scope'])) {
            $remaining['scope'] = 'all';
        }
        $target = $normalized . ($remaining ? ('?' . http_build_query($remaining)) : '');
        header('Location: ' . $target, true, 303);
        exit;
    }

    $filterState = [];
    $hasAllowedParameter = false;
    $hasFilterParameter = false;
    foreach ($_GET as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $hasAllowedParameter = true;
        if ($normalized !== '/admin/offers' || (string)$key !== 'scope') {
            $hasFilterParameter = true;
        }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $filterState[(string)$key] = $clean; }
    }

    // Ein Menülink wie /admin/offers?scope=mine wählt nur die Ansicht aus.
    // Er darf den zuvor darin gespeicherten Suchbegriff nicht löschen.
    if ($normalized === '/admin/offers' && $hasAllowedParameter && !$hasFilterParameter) {
        $saved = $_SESSION[$storeKey][$memoryKey]['query'] ?? null;

        // Bereits bestehende Sessions aus der Zeit vor den getrennten
        // Angebotsansichten einmalig weiterverwenden.
        if (!is_array($saved)) {
            $legacy = $_SESSION[$storeKey][$normalized] ?? null;
            $legacyQuery = is_array($legacy['query'] ?? null) ? $legacy['query'] : null;
            $requestedScope = str_replace('/admin/offers|scope=', '', $memoryKey);
            $legacyScope = trim(is_scalar($legacyQuery['scope'] ?? null) ? (string)$legacyQuery['scope'] : '');
            if ($legacyQuery && (($requestedScope === 'all' && !in_array($legacyScope, ['mine', 'approvals'], true)) || $legacyScope === $requestedScope)) {
                $saved = $legacyQuery;
                $_SESSION[$storeKey][$memoryKey] = [
                    'query' => $legacyQuery,
                    'saved_at' => (int)($legacy['saved_at'] ?? time()),
                ];
            }
        }

        if (is_array($saved) && $saved) {
            $merged = $saved;
            if (isset($filterState['scope'])) { $merged['scope'] = $filterState['scope']; }
            $targetQuery = http_build_query($merged);
            $currentQuery = http_build_query($filterState);
            if ($targetQuery !== '' && $targetQuery !== $currentQuery) {
                header('Location: '.$normalized.'?'.$targetQuery, true, 303);
                exit;
            }
        }
        return;
    }

    if ($hasAllowedParameter) {
        $_SESSION[$storeKey][$memoryKey] = [
            'query' => $filterState,
            'saved_at' => time(),
        ];
        // Begrenzung gegen unkontrolliertes Session-Wachstum.
        if (count($_SESSION[$storeKey]) > 60) {
            uasort($_SESSION[$storeKey], static fn(array $a, array $b): int => ((int)($a['saved_at'] ?? 0)) <=> ((int)($b['saved_at'] ?? 0)));
            while (count($_SESSION[$storeKey]) > 50) { array_shift($_SESSION[$storeKey]); }
        }
        if (isset($_GET['_filter_state_only'])) {
            http_response_code(204);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            exit;
        }
        return;
    }

    $saved = $_SESSION[$storeKey][$memoryKey]['query'] ?? null;
    if (!is_array($saved) || !$saved) { return; }

    // Nicht-filterbezogene Hinweise (z. B. saved=1) bleiben erhalten.
    $merged = $saved;
    foreach ($_GET as $key => $value) {
        if ($key === '_filter_reset' || isset($allowed[(string)$key])) { continue; }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $merged[(string)$key] = $clean; }
    }
    $query = http_build_query($merged);
    if ($query === '') { return; }
    header('Location: ' . $normalized . '?' . $query, true, 303);
    exit;
}

function page_end(): void { Layout::pageEnd(); }
function alert_saved(): void { Ui::alertSaved(); }

function permission_category_label(string $category): string
{
    $labels = [
        'backend' => 'Backend',
        'customers' => 'Kunden',
        'offers' => 'Angebote',
        'settings' => 'Einstellungen',
        'users' => 'Benutzer & Rollen',
        'security' => 'Sicherheit',
        'system' => 'System',
        'blocks' => 'Bausteine & Preise',
        'communication' => 'Kommunikation',
        'newsletters' => 'Newsletter',
        'revenue' => 'Umsätze & Deckungsbeiträge',
    ];
    return $labels[$category] ?? ucfirst($category);
}

function status_label(string $status): string { return Ui::statusLabel($status); }

function require_login(): void { Auth::requireLogin(); }

function improvement_suggestion_sysadmin_recipients(PDO $pdo): array {
    $stmt = $pdo->query('SELECT DISTINCT LOWER(TRIM(u.email)) AS email
        FROM users u
        JOIN user_roles ur ON ur.user_id=u.id
        JOIN roles r ON r.id=ur.role_id
        WHERE u.status="active" AND (LOWER(r.code)="sysadmin" OR LOWER(r.name)="sysadmin") AND TRIM(COALESCE(u.email,""))<>""
        ORDER BY email');
    $recipients = [];
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $email) {
        $email = trim((string)$email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $recipients[$email] = $email; }
    }
    return array_values($recipients);
}

function improvement_suggestion_safe_page_url(string $url): string {
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
    $parts = parse_url($url);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $requestHost = explode(':', $requestHost, 2)[0];
    return in_array($scheme, ['http','https'], true) && $host !== '' && $requestHost !== '' && hash_equals($requestHost, $host)
        ? $url
        : '';
}

function improvement_suggestion_safe_referrer_url(string $url): string {
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
    $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
    return in_array($scheme, ['http','https'], true) ? $url : '';
}

function improvement_suggestion_reply_schema_ensure(PDO $pdo): void {
    if (db_table_exists($pdo, 'improvement_suggestion_replies')) { return; }
    $pdo->exec("CREATE TABLE IF NOT EXISTS improvement_suggestion_replies (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        suggestion_id BIGINT UNSIGNED NOT NULL,
        sender_user_id INT UNSIGNED NULL,
        sender_name VARCHAR(190) NULL,
        sender_email VARCHAR(190) NULL,
        recipient_email VARCHAR(190) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        body_text MEDIUMTEXT NOT NULL,
        status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        error_message TEXT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        INDEX idx_improvement_suggestion_replies_suggestion (suggestion_id, created_at),
        INDEX idx_improvement_suggestion_replies_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function improvement_suggestion_send_reply(PDO $pdo, array $suggestion, string $subject, string $message): array {
    $suggestionId = (int)($suggestion['id'] ?? 0);
    $recipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
    $subject = trim((string)(preg_replace('/[\r\n]+/u', ' ', $subject) ?? $subject));
    $message = trim($message);
    $replyId = 0;
    $sent = false;
    $error = '';
    $currentUser = Auth::user() ?: [];
    $senderUserId = (int)($currentUser['id'] ?? current_user_id() ?? 0);
    $senderName = trim((string)($currentUser['name'] ?? '')) ?: 'Systemadministration';
    $senderEmail = strtolower(trim((string)($currentUser['email'] ?? '')));

    try {
        if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Der Absender besitzt keine gültige E-Mail-Adresse.'); }
        if ($subject === '') { throw new RuntimeException('Bitte einen Betreff eingeben.'); }
        if (mb_strlen($subject, 'UTF-8') > 190) { throw new RuntimeException('Der Betreff darf höchstens 190 Zeichen enthalten.'); }
        if ($message === '') { throw new RuntimeException('Bitte eine Antwort eingeben.'); }
        if (mb_strlen($message, 'UTF-8') > 20000) { throw new RuntimeException('Die Antwort darf höchstens 20.000 Zeichen enthalten.'); }

        improvement_suggestion_reply_schema_ensure($pdo);
        $insertParams = [
            ':suggestion_id'=>$suggestionId,
            ':sender_user_id'=>$senderUserId > 0 ? $senderUserId : null,
            ':sender_name'=>$senderName,
            ':sender_email'=>filter_var($senderEmail, FILTER_VALIDATE_EMAIL) ? $senderEmail : null,
            ':recipient_email'=>$recipient,
            ':subject'=>$subject,
            ':body_text'=>$message,
        ];
        $insertSql = 'INSERT INTO improvement_suggestion_replies
            (suggestion_id,sender_user_id,sender_name,sender_email,recipient_email,subject,body_text,status,error_message,sent_at,created_at,updated_at)
            VALUES (:suggestion_id,:sender_user_id,:sender_name,:sender_email,:recipient_email,:subject,:body_text,"pending",NULL,NULL,NOW(),NOW())';
        if (method_exists($pdo, 'withoutAudit')) {
            $pdo->withoutAudit(function ($plainPdo) use ($insertSql, $insertParams, &$replyId): void {
                $insert = $plainPdo->prepare($insertSql);
                $insert->execute($insertParams);
                $replyId = (int)$plainPdo->lastInsertId();
            });
        } else {
            $insert = $pdo->prepare($insertSql);
            $insert->execute($insertParams);
            $replyId = (int)$pdo->lastInsertId();
        }
        if ($replyId <= 0) { throw new RuntimeException('Der Antwortversuch konnte nicht protokolliert werden.'); }

        $submitterName = trim((string)($suggestion['user_name'] ?? ''));
        $originalSubject = trim((string)($suggestion['subject'] ?? ''));
        $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
            .($submitterName !== '' ? '<p>Hallo '.e($submitterName).',</p>' : '')
            .'<div style="white-space:pre-wrap">'.nl2br(e($message)).'</div>'
            .'<p style="margin-top:24px;color:#667085"><strong>Ihre Meldung:</strong> #'.$suggestionId
            .($originalSubject !== '' ? ' · '.e($originalSubject) : '').'</p>'
            .'<p style="color:#667085">Freundliche Grüße<br>'.e($senderName).'<br>Wenzel WeConnect Systemadministration</p>'
            .'</div>';
        $fromEmail = trim((string)offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
            ? $senderEmail
            : trim((string)offer_setting_value('offer_mail_reply_to', $fromEmail));
        $bcc = trim((string)offer_setting_value('offer_mail_archive_bcc', ''));
        if (!\App\Services\MailDeliveryService::text($recipient, $subject, $mailBody, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
            throw new RuntimeException('Der konfigurierte Mailversand hat die Antwort nicht angenommen.');
        }

        $pdo->prepare('UPDATE improvement_suggestion_replies SET status="sent",error_message=NULL,sent_at=NOW(),updated_at=NOW() WHERE id=:id')
            ->execute([':id'=>$replyId]);
        $sent = true;
    } catch (Throwable $replyError) {
        $error = mb_substr($replyError->getMessage(), 0, 4000, 'UTF-8');
        if ($replyId > 0) {
            try {
                $pdo->prepare('UPDATE improvement_suggestion_replies SET status="failed",error_message=:error,sent_at=NULL,updated_at=NOW() WHERE id=:id')
                    ->execute([':error'=>$error, ':id'=>$replyId]);
            } catch (Throwable) {}
        }
        error_log('Improvement suggestion reply failed for #'.$suggestionId.': '.$error);
    }

    Audit::log(
        $sent ? 'improvement_suggestion.reply_sent' : 'improvement_suggestion.reply_failed',
        current_user_id(),
        'improvement_suggestion',
        (string)$suggestionId,
        ['reply_id'=>$replyId ?: null, 'recipient'=>$recipient, 'subject'=>$subject, 'error'=>$error]
    );
    return ['sent'=>$sent, 'reply_id'=>$replyId, 'recipient'=>$recipient, 'error'=>$error];
}

function improvement_suggestion_notify_sysadmins(PDO $pdo, array $suggestion): array {
    return \App\Services\ImprovementSuggestionNotificationService::sysadmins($pdo, $suggestion);
}

function improvement_suggestion_notify_submitter(PDO $pdo, array $suggestion): array {
    return \App\Services\ImprovementSuggestionNotificationService::submitter($pdo, $suggestion);
}

function serve_login_logo_cropped_svg(string $file): void {
    if (!is_file($file)) { http_response_code(404); exit; }
    $svg = file_get_contents($file);
    if ($svg === false) { http_response_code(404); exit; }
    // Das ausgelieferte Wenzel-Logo hat eine quadratische 1190er ViewBox,
    // während das eigentliche Logo nur mittig in einem schmalen Bereich liegt.
    // Für die Login-Seite wird deshalb nur der tatsächliche Logo-Bereich ausgeliefert.
    $svg = preg_replace('/<svg\b([^>]*)viewBox="[^"]*"/i', '<svg$1viewBox="450 556 300 78"', $svg, 1);
    if ($svg === null) { $svg = file_get_contents($file) ?: ''; }
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=300');
    echo $svg;
    exit;
}

/**
 * v586: Lead-Inhalte können historisch als Editor.js-JSON oder als Klartext
 * gespeichert sein. Für Detailansicht und Formular beide Formate sauber
 * normalisieren, damit niemals der JSON-Rohwert sichtbar wird.
 */

// LEAD-005 / LEAD-006: benutzerspezifische Microsoft-365-Kalenderverbindung

/**
 * Liefert einen stabilen Vergleichswert für jene Lead-Daten, die den
 * Outlook-Termin und damit mögliche Teilnehmer-E-Mails tatsächlich ändern.
 * Status, Ergebnis, Wiedervorlage und interne Bearbeitungsdaten gehören
 * ausdrücklich nicht dazu.
 */

// v1352: mehrere Microsoft-Konten und lesbare Postfächer je WeConnect-Benutzer.
// Kalenderverbindungen bleiben aus Rückwärtskompatibilitätsgründen in
// user_m365_calendar_connections. Der Mailimport verwendet das getrennte Modell.

/** Rendert die Kundendetailseite für den zentralen Router und den Legacy-Fallback. */

function offers_tables_ready(): bool {
    try {
        $pdo = Database::pdo();
        foreach (['offer_settings','offer_templates','offers','offer_sections','offer_items','offer_documents'] as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            if (!$stmt || !$stmt->fetchColumn()) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

function require_offers_ready(): void {
    if (offers_tables_ready()) {
        return;
    }
    page_start('Angebotstool noch nicht installiert', 'Die Datenbanktabellen für Angebote fehlen noch.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die Angebots-Migration ausführen. Danach funktioniert der Angebotsbereich.</p></div>';
    echo '<div class="w-form-panel"><h2 class="w-card-title">Auszuführender Befehl</h2><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/006_offer_tool_preparation.sql</pre>';
    echo '<p class="w-card-subtitle">Wenn die Migration bereits ausgeführt wurde, bitte prüfen, ob sie gegen die richtige Datenbank <strong>wenzel_db</strong> gelaufen ist.</p></div>';
    page_end();
    exit;
}

function offer_setting(string $key, string $default = ''): string {
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $v = $stmt->fetchColumn();
        return $v !== false && $v !== null && $v !== '' ? (string)$v : $default;
    } catch (Throwable) {
        return $default;
    }
}

function wenzel_contact_display_name(array $row): string {
    return trim((string)($row['name'] ?? '')) ?: trim((string)($row['title'] ?? '').' '.(string)($row['first_name'] ?? '').' '.(string)($row['last_name'] ?? ''));
}

function offer_setting_value(string $key, string $default = ''): string {
    static $settings = null;
    static $singleCache = [];

    $key = trim($key);
    if ($key === '') { return $default; }

    // Performance-Fix v261:
    // Früher hat jeder Aufruf eine eigene SELECT-Abfrage erzeugt. In der PDF-Erzeugung
    // wird diese Funktion dutzende Male aufgerufen (Schriften, Footer, Icons, Margins,
    // Textbausteine). Das erzeugt spürbare Wartezeit. Deshalb laden wir die aktiven
    // Einstellungen pro Request einmalig und lesen danach nur noch aus RAM.
    if ($settings === null) {
        $settings = [];
        try {
            $stmt = Database::pdo()->query('SELECT setting_key, setting_value FROM offer_settings WHERE is_active=1');
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $k = (string)($row['setting_key'] ?? '');
                    if ($k !== '') { $settings[$k] = (string)($row['setting_value'] ?? ''); }
                }
            }
        } catch (Throwable) {
            $settings = [];
        }
    }

    if (array_key_exists($key, $settings)) {
        $value = (string)$settings[$key];
        return $value !== '' ? $value : $default;
    }

    // Fallback für Installationen, bei denen offer_settings noch nicht vollständig ist.
    if (array_key_exists($key, $singleCache)) {
        $value = $singleCache[$key];
        return $value !== '' ? $value : $default;
    }
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $v = $stmt->fetchColumn();
        $singleCache[$key] = ($v !== false && $v !== null) ? (string)$v : '';
        return $singleCache[$key] !== '' ? $singleCache[$key] : $default;
    } catch (Throwable) {
        $singleCache[$key] = '';
        return $default;
    }
}

function wenzel_system_cron_key(bool $create = false): string {
    static $createdKey = '';
    if ($createdKey !== '') { return $createdKey; }
    $key = trim((string)offer_setting_value('system_cron_key', ''));
    if ($key === '' && $create) {
        $key = bin2hex(random_bytes(32));
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
            'system_cron_key',
            $key,
            'text',
            'System-Cron-Schlüssel',
            'Gemeinsamer Schlüssel für alle serverseitigen Cronjobs.'
        );
        $createdKey = $key;
    }
    return $key;
}

function wenzel_cron_provided_key(): string {
    $provided = trim((string)($_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? '')));
    if ($provided === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])
        && preg_match('/^Bearer\s+(.+)$/i', (string)$_SERVER['HTTP_AUTHORIZATION'], $matches)) {
        $provided = trim((string)$matches[1]);
    }
    return $provided;
}

function wenzel_cron_status_record(string $name, array $payload): void {
    $name = preg_replace('/[^a-z0-9_\\-]/i', '_', trim($name));
    if ($name === '') { return; }
    $payload = ['recorded_at'=>date('Y-m-d H:i:s'), 'build'=>defined('WENZEL_BUILD_ID') ? WENZEL_BUILD_ID : null] + $payload;
    try {
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
            'cron_status_'.$name,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'json',
            'Cronstatus '.$name,
            'Letzter bekannter Aufruf und Ergebnis des Cronjobs.'
        );
    } catch (Throwable) {}
}

function wenzel_cron_status_read(string $name): array {
    $raw = trim((string)offer_setting_value('cron_status_'.$name, ''));
    if ($raw === '') { return []; }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function wenzel_cron_status_line(array $cron): string {
    if (!$cron) { return 'Cron: noch kein Aufruf registriert.'; }
    $recordedAt = trim((string)($cron['recorded_at'] ?? ''));
    $status = trim((string)($cron['status'] ?? ''));
    $message = trim((string)($cron['message'] ?? ''));
    $reason = trim((string)($cron['reason'] ?? ''));
    $parts = ['Cron'];
    if ($recordedAt !== '') { $parts[] = 'letzter Aufruf '.$recordedAt; }
    if ($status !== '') { $parts[] = $status; }
    if (!empty($cron['skipped']) && $reason !== '') { $parts[] = 'übersprungen: '.$reason; }
    if ($message !== '') { $parts[] = $message; }
    if (!empty($cron['error'])) { $parts[] = 'Fehler: '.trim((string)$cron['error']); }
    return implode(' · ', $parts);
}

function design_setting_value(string $key, string $default = ''): string {
    static $settings = null;
    static $singleCache = [];
    $key = trim($key);
    if ($key === '') { return $default; }
    if ($settings === null) {
        $settings = [];
        try {
            if (db_table_exists(Database::pdo(), 'design_settings')) {
                $stmt = Database::pdo()->query('SELECT setting_key, setting_value FROM design_settings WHERE is_active=1');
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $k = (string)($row['setting_key'] ?? '');
                        if ($k !== '') { $settings[$k] = (string)($row['setting_value'] ?? ''); }
                    }
                }
            }
        } catch (Throwable) { $settings = []; }
    }
    if (array_key_exists($key, $settings)) {
        $value = (string)$settings[$key];
        return $value !== '' ? $value : $default;
    }
    if (array_key_exists($key, $singleCache)) {
        $value = $singleCache[$key];
        return $value !== '' ? $value : $default;
    }
    try {
        if (db_table_exists(Database::pdo(), 'design_settings')) {
            $stmt = Database::pdo()->prepare('SELECT setting_value FROM design_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
            $stmt->execute([':k'=>$key]);
            $v = $stmt->fetchColumn();
            $singleCache[$key] = ($v !== false && $v !== null) ? (string)$v : '';
            return $singleCache[$key] !== '' ? $singleCache[$key] : $default;
        }
    } catch (Throwable) {}
    $singleCache[$key] = '';
    return $default;
}

function admin_brand_title(): string { return trim((string)design_setting_value('admin_brand_title', 'Wenzel Admin')) ?: 'Wenzel Admin'; }
function admin_brand_subtitle(): string { return trim((string)design_setting_value('admin_brand_subtitle', 'Angebots- und Kalkulationstool')) ?: 'Angebots- und Kalkulationstool'; }
function login_brand_subtitle(): string { return trim((string)design_setting_value('login_brand_subtitle', 'Einheitlicher Backend-Zugang')) ?: 'Einheitlicher Backend-Zugang'; }

function format_eur(float $value): string {
    return number_format($value, 2, ',', '.') . ' EUR';
}

function format_price_number(float $value): string {
    return number_format($value, 2, ',', '.');
}

function branding_asset_path(string $key): ?string {
    try {
        $stmt = Database::pdo()->prepare('SELECT file_path FROM branding_assets WHERE asset_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $path = $stmt->fetchColumn();
        if (!$path) {
            return null;
        }
        $file = realpath(__DIR__ . '/../' . (string)$path);
        $root = realpath(__DIR__ . '/../storage/branding');
        if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
            return null;
        }
        return $file;
    } catch (Throwable) {
        return null;
    }
}

function wenzel_contact_asset_path(?array $contact, string $field): ?string {
    if (!$contact || empty($contact[$field])) {
        return null;
    }
    $rel = (string)$contact[$field];
    $file = realpath(__DIR__ . '/../' . $rel);
    $root = realpath(__DIR__ . '/../storage/contacts');
    if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
        return null;
    }
    return $file;
}

function wenzel_contact_asset_url(?array $contact, string $type): string {
    $id = (int)($contact['id'] ?? 0);
    if ($id <= 0 || !in_array($type, ['photo','signature'], true)) {
        return '';
    }
    return '/admin/offers/contact-asset?id=' . $id . '&type=' . $type;
}

function save_wenzel_contact_upload(array $file, string $kind, int $maxBytes = 5242880): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Upload fehlgeschlagen.');
    }
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Die Datei ist zu groß. Maximal 5 MB erlaubt.');
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = $kind === 'signature' ? ['svg'] : ['jpg','jpeg','png','webp','svg'];
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException($kind === 'signature' ? 'Für die Unterschrift ist nur SVG erlaubt.' : 'Für das Foto sind JPG, PNG, WEBP oder SVG erlaubt.');
    }
    $dir = __DIR__ . '/../storage/contacts/' . $kind;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $filename = $kind . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        throw new RuntimeException('Datei konnte nicht gespeichert werden.');
    }
    return 'storage/contacts/' . $kind . '/' . $filename;
}

function save_customer_logo_upload(array $file, int $maxBytes = 5242880): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Kundenlogo-Upload fehlgeschlagen.');
    }
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Das Kundenlogo ist zu groß. Maximal 5 MB erlaubt.');
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','webp','svg'];
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException('Für das Kundenlogo sind JPG, PNG, WEBP oder SVG erlaubt.');
    }
    $dir = __DIR__ . '/../storage/customers/logos';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $filename = 'customer-logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        throw new RuntimeException('Kundenlogo konnte nicht gespeichert werden.');
    }
    return 'storage/customers/logos/' . $filename;
}

function customer_logo_path(?array $customer): ?string {
    if (!$customer || empty($customer['customer_logo_path'])) {
        return null;
    }
    $rel = ltrim((string)$customer['customer_logo_path'], '/');
    if ($rel === '' || str_contains($rel, '..')) {
        return null;
    }

    // Serverstände waren bereits unterschiedlich aufgebaut: storage/ kann neben public/
    // liegen oder direkt unter public/. Für die PDF-Erzeugung muss daher der echte
    // lokale Dateipfad robust aufgelöst werden; eine Admin-URL reicht mPDF nicht.
    $candidates = [
        __DIR__ . '/../' . $rel,
        __DIR__ . '/' . $rel,
    ];
    $roots = array_filter([
        realpath(__DIR__ . '/../storage/customers/logos'),
        realpath(__DIR__ . '/storage/customers/logos'),
    ]);

    foreach ($candidates as $candidate) {
        $file = realpath($candidate);
        if (!$file || !is_file($file)) {
            continue;
        }
        foreach ($roots as $root) {
            if (str_starts_with($file, $root)) {
                return $file;
            }
        }
    }
    return null;
}

function customer_logo_url(int $customerId): string {
    return '/admin/customers/logo?id=' . $customerId;
}

/** Liefert alle aktiven Ansprechpartner einer Angebotsrolle. */

/**
 * Liefert den Verfasser eines Angebots als Wenzel-Ansprechpartner.
 * Ein verknüpfter Ansprechpartner ist führend; ohne Verknüpfung werden die
 * Benutzerstammdaten verwendet. Maßgeblich ist immer offers.created_by.
 */

/**
 * Hinterlegt den verknüpften Wenzel-Kontakt des Angebotsverfassers dauerhaft
 * als Innendienst, sofern für das Angebot noch kein Innendienst gespeichert ist.
 */

function wenzel_offer_contact_card_html(string $label, ?array $contact, int $offerId): string {
    if ($contact) {
        $showOnPdf = ((int)($contact['assignment_show_on_pdf'] ?? 1) === 1);
        $roleLine = trim((string)(($contact['role_title'] ?? '') ?: ($contact['department_name'] ?? '')));
        $phoneLine = (string)((($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')) ?: '—');
        $html = '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card">';
        $html .= '<div class="w-kpi-label">'.e($label).'</div>';
        $html .= '<div class="w-card-title">'.e((string)($contact['name'] ?? '—')).'</div>';
        $html .= '<div class="w-small w-muted">'.e($roleLine ?: '—').'</div>';
        $html .= '<div class="w-small">'.e((string)(($contact['email'] ?? '') ?: '—')).' · '.e($phoneLine).'</div>';
        if (!$showOnPdf) {
            $html .= '<div class="w-small w-muted uk-margin-small-top"><span uk-icon="warning"></span> Ausgewählt, aber nicht im PDF angedruckt.</div>';
        }
        $html .= '</div>';
        return $html;
    }
    return '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">'.e($label).'</div><div class="w-card-title">Nicht ausgewählt</div><div class="w-small w-muted"><a href="/admin/offers/edit?id='.(int)$offerId.'">Jetzt festlegen</a></div></div>';
}

/** @return array{website:string,url:string} */

function wenzel_absolute_admin_url(string $path): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'weconnect.wenzel-logistics.com');
    return $scheme . '://' . $host . $path;
}

function wenzel_public_base_url(): string {
    $configured = trim((string)Env::get('APP_URL', ''));
    if ($configured !== '') { return rtrim($configured, '/'); }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

/**
 * Protokolliert einen erfolgreich erzeugten PDF-Abruf über den öffentlichen
 * Angebotslink. Sensible Header (Cookie, Authorization) und der Zugriffstoken
 * werden absichtlich nicht übernommen.
 */

function wenzel_offer_admin_url(int $offerId): string {
    $base = trim((string)offer_setting_value('app_url', ''));
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . '/admin/offers/show?id=' . $offerId;
}

function wenzel_log_test_mail(?int $sentBy, string $to, string $subject, string $body, string $replyTo, string $status, string $error = ''): void {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_mail_log')) { return; }
        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (NULL,:sent_by,:to_email,NULL,NULL,:reply_to,:subject,:body,NULL,:status,:error,NOW())')->execute([
            ':sent_by'=>$sentBy,
            ':to_email'=>$to,
            ':reply_to'=>$replyTo,
            ':subject'=>$subject,
            ':body'=>$body,
            ':status'=>$status,
            ':error'=>$error,
        ]);
    } catch (Throwable) {}
}

function wenzel_recent_test_mails(int $limit = 10): array {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_mail_log')) { return []; }
        $limit = max(1, min(25, $limit));
        $stmt = $pdo->query('SELECT * FROM offer_mail_log WHERE offer_id IS NULL ORDER BY created_at DESC LIMIT '.$limit);
        return $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable) {
        return [];
    }
}

function wenzel_offer_contact_labels(PDO $pdo, array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !db_table_exists($pdo, 'wenzel_contacts')) { return []; }
    try {
        $ph=[]; $params=[];
        foreach ($ids as $i=>$id) { $key=':contact_label_'.$i; $ph[]=$key; $params[$key]=$id; }
        $stmt=$pdo->prepare('SELECT id, name, email FROM wenzel_contacts WHERE id IN ('.implode(',', $ph).') ORDER BY name');
        $stmt->execute($params);
        $labels=[];
        foreach (($stmt->fetchAll() ?: []) as $row) {
            $label=trim((string)($row['name'] ?? ''));
            $email=trim((string)($row['email'] ?? ''));
            $labels[] = $label !== '' ? ($email !== '' ? $label.' · '.$email : $label) : ($email !== '' ? $email : ('Kontakt #'.(int)$row['id']));
        }
        return $labels;
    } catch (Throwable $e) { return []; }
}

/**
 * v1428: Serverseitige Livesuche für die Angebotsanlage.
 * Die Endpunkte liefern bewusst nur kleine, strukturierte Ergebnismengen.
 */

/**
 * v1335: Stellt die Angebotsstati fuer den Freigabeprozess technisch bereit.
 *
 * Bestehende ENUM-Werte werden aus dem aktuellen Schema ausgelesen und
 * unverändert übernommen; approval_pending und approved werden direkt vor sent ergänzt.
 * Bei VARCHAR-Spalten ist keine Strukturänderung erforderlich.
 */

/**
 * v1336: Informiert nach erteilter Freigabe den Anforderer und den im Angebot
 * zugeordneten Außendienst. Doppelte E-Mail-Adressen werden zusammengeführt.
 * Der Mailversand ist bewusst nachgelagert: Eine technische Mailstörung darf
 * die bereits fachlich erteilte Freigabe nicht zurücknehmen.
 */

function db_column_exists(string $table, string $column): bool {
    try {
        $stmt = Database::pdo()->query("SHOW COLUMNS FROM {$table} LIKE " . Database::pdo()->quote($column));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function wenzel_qr_svg_data_uri(string $value, int $size = 116): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    try {
        if (!class_exists('Endroid\\QrCode\\QrCode') || !class_exists('Endroid\\QrCode\\Writer\\SvgWriter')) { return ''; }
        $qrCodeClass = 'Endroid\\QrCode\\QrCode';
        $writerClass = 'Endroid\\QrCode\\Writer\\SvgWriter';
        $qrCode = new $qrCodeClass(data: $value, size: max(32, $size), margin: 6);
        $writer = new $writerClass();
        $result = $writer->write($qrCode);
        if (method_exists($result, 'getString')) {
            $svg = $result->getString();
            if (trim($svg) !== '') { return 'data:image/svg+xml;base64,' . base64_encode($svg); }
        }
    } catch (Throwable $e) {}
    return '';
}

function offer_bool_from_post(string $name): bool {
    $value = $_POST[$name] ?? '0';
    if (is_array($value)) { $value = reset($value); }
    return in_array((string)$value, ['1','yes','ja','true','on'], true);
}

function offer_country_options_for_checkboxes(): array {
    try {
        $pdo = Database::pdo();
        if (function_exists('db_table_exists') && db_table_exists($pdo, 'freight_countries')) {
            $rows = $pdo->query('SELECT country_code, name FROM freight_countries WHERE is_active=1 ORDER BY sort_order,name,country_code')->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                if ($code === '') { continue; }
                $name = trim((string)($row['name'] ?? ''));
                $out[$code] = $name !== '' ? $name . ' (' . $code . ')' : $code;
            }
            if ($out) { return $out; }
        }
    } catch (Throwable) {}
    return [
        'AT' => 'Österreich (AT)',
        'DE' => 'Deutschland (DE)',
        'CH' => 'Schweiz (CH)',
        'IT' => 'Italien (IT)',
        'SI' => 'Slowenien (SI)',
        'HU' => 'Ungarn (HU)',
        'CZ' => 'Tschechien (CZ)',
        'SK' => 'Slowakei (SK)',
        'HR' => 'Kroatien (HR)',
        'PL' => 'Polen (PL)',
        'NL' => 'Niederlande (NL)',
        'BE' => 'Belgien (BE)',
        'FR' => 'Frankreich (FR)',
    ];
}

function wenzel_current_user_has_role(string $codeOrName): bool {
    $uid = (int)(current_user_id() ?: 0);
    if ($uid <= 0) { return false; }
    $needle = strtolower(trim($codeOrName));
    if ($needle === '') { return false; }
    try {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code)=:needle OR LOWER(r.name)=:needle) LIMIT 1');
        $stmt->execute([':uid'=>$uid, ':needle'=>$needle]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) { return false; }
}

/** Der Bearbeiter der Preisantwort ist führend; ältere Anfragen fallen auf ihre Disponentenliste zurück. */

function wenzel_yes_no_label(mixed $value): string { return ((string)$value === '1' || $value === 1 || $value === true || (string)$value === 'yes') ? 'Ja' : 'Nein'; }

function slugify_offer_block_name(string $name): string {
    $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue'];
    $name = strtr($name, $map);
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name));
    $slug = trim((string)$slug, '_');
    return $slug !== '' ? $slug : 'baustein';
}

/**
 * v522: Strukturregelbasierte Angebots-Engine
 *
 * Diese Engine ist die verbindliche Quelle für:
 * - Bereichserkennung
 * - Parent/Child-Zuordnung
 * - Sortierung/Reihenfolge
 * - Nummerierung
 * - PDF-Gruppierung
 * - Prüfung
 *
 * Gespeicherte Child-IDs bleiben nur noch als Legacy-Information erhalten,
 * steuern aber nicht mehr primär die Angebotsstruktur.
 */

function wenzel_mail_settings_storage_ready(): array {
    $result = [
        'offer_settings' => false,
        'offer_mail_log' => false,
        'offer_mail_log_nullable_offer_id' => false,
        'messages' => [],
    ];
    try {
        $pdo = Database::pdo();
        $result['offer_settings'] = db_table_exists($pdo, 'offer_settings');
        $result['offer_mail_log'] = db_table_exists($pdo, 'offer_mail_log');
        if ($result['offer_mail_log']) {
            $stmt = $pdo->query("SHOW COLUMNS FROM offer_mail_log LIKE 'offer_id'");
            $col = $stmt ? $stmt->fetch() : null;
            $result['offer_mail_log_nullable_offer_id'] = $col && strtoupper((string)($col['Null'] ?? '')) === 'YES';
        }
    } catch (Throwable $e) {
        $result['messages'][] = $e->getMessage();
    }
    if (!$result['offer_settings']) {
        $result['messages'][] = 'Tabelle offer_settings fehlt oder ist nicht erreichbar.';
    }
    if (!$result['offer_mail_log']) {
        $result['messages'][] = 'Tabelle offer_mail_log fehlt; Mailprotokollierung ist nicht aktiv.';
    }
    if ($result['offer_mail_log'] && !$result['offer_mail_log_nullable_offer_id']) {
        $result['messages'][] = 'offer_mail_log.offer_id ist noch NOT NULL; Testmails ohne Angebot können nicht protokolliert werden. Migration 052/053 ausführen.';
    }
    return $result;
}

function wenzel_mail_settings_status_box(): void {
    $status = wenzel_mail_settings_storage_ready();
    $transport = offer_setting_value('offer_mail_transport', 'php_mail');
    $from = trim((string)offer_setting_value('offer_mail_from_email', ''));
    $smtpHost = trim((string)offer_setting_value('offer_mail_smtp_host', ''));
    $smtpPort = trim((string)offer_setting_value('offer_mail_smtp_port', '587'));
    $smtpEnc = trim((string)offer_setting_value('offer_mail_smtp_encryption', 'tls'));

    $problems = $status['messages'];
    if ($transport === 'smtp' && $smtpHost === '') {
        $problems[] = 'SMTP ist gewählt, aber kein SMTP-Host eingetragen.';
    }
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $problems[] = 'Die technische Absenderadresse fehlt oder ist ungültig.';
    }

    if ($problems) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Maileinstellungen prüfen</strong><ul class="uk-margin-small-top">';
        foreach ($problems as $problem) { echo '<li>'.e((string)$problem).'</li>'; }
        echo '</ul><div class="w-small">Bitte die Migrationen <code>050</code>, <code>051</code> und <code>052/053</code> prüfen und danach die Einstellungen speichern.</div></div>';
    } else {
        echo '<div class="uk-alert-success" uk-alert><strong>Mail-Grundkonfiguration geladen.</strong><br>Aktiver Versandweg: <code>'.e($transport).'</code>'.($transport === 'smtp' ? ' · SMTP: <code>'.e($smtpHost.':'.$smtpPort.' / '.$smtpEnc).'</code>' : '').'</div>';
    }
}

function wenzel_require_mail_credentials_superadmin(): void {
    if (current_user_is_superadmin()) { return; }
    http_response_code(403);
    exit('Keine Berechtigung für Mail-Zugangsdaten.');
}

function wenzel_mail_smtp_credentials_change_requested(): bool {
    if (trim((string)($_POST['offer_mail_m365_client_secret'] ?? '')) !== ''
        || trim((string)($_POST['offer_mail_smtp_password'] ?? '')) !== '') {
        return true;
    }
    foreach ([
        'offer_mail_smtp_host', 'offer_mail_smtp_port', 'offer_mail_smtp_encryption',
        'offer_mail_smtp_username', 'offer_mail_smtp_helo', 'offer_mail_smtp_timeout',
    ] as $key) {
        if (array_key_exists($key, $_POST)
            && trim((string)$_POST[$key]) !== trim(offer_setting_value($key, ''))) {
            return true;
        }
    }
    return false;
}

function svs_scale_ready(): bool {
    try {
        $stmt = Database::pdo()->query("SHOW TABLES LIKE " . Database::pdo()->quote('offer_svs_insurance_scale'));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

http_response_code(404); view_header('Nicht gefunden'); echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Seite nicht gefunden.</div><a href="/admin">Zum Admin-Bereich</a></main>'; view_footer();
