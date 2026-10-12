<?php
declare(strict_types=1);
// Local synthetic preview only. No production bootstrap, credentials or writes.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$root=dirname(__DIR__,2);$public=$root.'/public';
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) {
    $file=realpath($public.$path);
    if ($file && str_starts_with($file,$public.'/') && is_file($file) && !str_ends_with($file,'.php')) return false;
    http_response_code(404);exit;
}
if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') { http_response_code(405);exit; }
if ($path==='/customer') { ob_start(); require __DIR__.'/customer_form_sections_page.php'; $html=(string)ob_get_clean(); echo str_replace('</body>','<script src="/assets/admin/responsive-admin.js"></script></body>',$html);exit; }
if ($path!=='/delivery') { http_response_code(404);exit; }
require $root.'/app/bootstrap.php';
$o=['id'=>21,'customer_preferred_offer_delivery'=>$_GET['preference']??''];
$offerCustomerSendAllowed=!isset($_GET['locked']);$offerPortalReady=true;$offerPortalUrl='/fixture-portal';
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Angebotsversand – synthetische Vorschau</title>
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head>
<body class="wc-design-system"><main class="uk-container w-container">
<h1>Angebotsversand</h1>
<div class="w-offer-action-surface"><div class="w-offer-action-groups-compact">
<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title">Bearbeitung &amp; Freigabe</div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button" href="/fixture-edit">Bearbeiten</a><a class="w-offer-action-button" href="/fixture-approval">Freigabe</a></div></div>
<?php require $root.'/app/Views/offers/customer-delivery-actions.php'; ?>
<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title">Dokumente &amp; Portal</div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button" href="/fixture-pdf">PDF öffnen</a></div></div>
<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title">Kommunikation</div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button" href="/fixture-internal">Intern senden</a></div></div>
</div></div></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>
