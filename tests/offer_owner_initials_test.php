<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Services/OfferListPageService.php');
$view = file_get_contents($root.'/app/Views/offers/index.php').file_get_contents($root.'/app/Views/offers/list-table.php');
$css = file_get_contents($root.'/public/assets/admin/admin-pro.css');
if (!is_string($controller) || !is_string($view) || !is_string($css)) {
    throw new RuntimeException('offer owner initials sources unavailable');
}

foreach (['owner.name owner_name', 'LEFT JOIN users owner ON owner.id=o.created_by'] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('offer owner query missing: '.$needle);
    }
}
foreach (['$ownerInitials', 'wc-owner-avatar', 'uk-tooltip', '<th class="wc-owner-cell">Inh.</th>'] as $needle) {
    if (!str_contains($view, $needle)) {
        throw new RuntimeException('offer owner presentation missing: '.$needle);
    }
}
if (!str_contains($css, '.wc-owner-avatar')) {
    throw new RuntimeException('offer owner avatar styling missing');
}
// Kundenbereich nutzt seit 04.11.2026 den gemeinsamen Tabellenbaustein (Inhaber-Initialen dort).
$customerShowService = file_get_contents($root.'/app/Services/CustomerDetailSections.php');
$customerShowView = file_get_contents($root.'/app/Views/customers/show.php');
if (!is_string($customerShowService) || !is_string($customerShowView) || !str_contains($customerShowView, "render('offers/list-table'") || !str_contains($customerShowService, 'owner.name AS owner_name') || !str_contains($customerShowView, 'customer-tab-panel-offers')) {
    throw new RuntimeException('customer offer tab owner initials missing');
}

fwrite(STDOUT, "offer owner initials test passed\n");
