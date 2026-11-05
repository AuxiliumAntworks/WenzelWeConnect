<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Services/OfferListPageService.php').file_get_contents($root.'/app/Services/OfferListRowService.php');
$service = file_get_contents($root.'/app/Services/OfferListContactService.php');
$view = file_get_contents($root.'/app/Views/offers/index.php').file_get_contents($root.'/app/Views/offers/list-table.php');
$css = file_get_contents($root.'/public/assets/admin/admin-pro.css');
foreach ([$controller, $service, $view, $css] as $source) {
    if (!is_string($source)) { throw new RuntimeException('Offer list contact source unavailable'); }
}
foreach (['OfferListContactService', "'offers'=>\$offers"] as $needle) {
    if (!str_contains($controller, $needle)) { throw new RuntimeException('Offer list enrichment missing: '.$needle); }
}
foreach (['offer_contact_assignments', '"sales","dispatcher"', 'spot_dispatcher_user_id', 'sales_contact_names', 'dispatcher_contact_names'] as $needle) {
    if (!str_contains($service, $needle)) { throw new RuntimeException('Offer list contact source incomplete: '.$needle); }
}
foreach (['title="Kundenbetreuer">KB</th>', 'title="Disponent">D</th>', '<th>Datum<br>', '$roleAvatars', 'wc-owner-avatar--sales', 'wc-owner-avatar--dispatcher', '$roleSearch', 'w-offer-list-actions__row--primary', 'w-offer-list-status-actions', 'w-offer-number-nowrap'] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('Offer list contact presentation missing: '.$needle); }
}
foreach (['.wc-owner-avatar--sales', '.wc-owner-avatar--dispatcher', '.wc-offer-role-avatars', '.w-offer-list-actions__row', '.w-offer-number-nowrap'] as $needle) {
    if (!str_contains($css, $needle)) { throw new RuntimeException('Offer list contact styling missing: '.$needle); }
}
if (str_contains($view, '$versionMeta') || str_contains($view, '>Version 1<')) {
    throw new RuntimeException('Offer list must not repeat the version beside the offer number');
}
if (str_contains($view, '/system/offers/hide') || str_contains($view, 'In Papierkorb verschieben')) {
    throw new RuntimeException('Offer list must not expose a delete or trash action');
}

echo "offer list contacts test passed\n";
