<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$view = file_get_contents($root.'/app/Views/offers/index.php');
$css = file_get_contents($root.'/public/assets/admin/admin-pro.css');
if (!is_string($controller) || !is_string($view) || !is_string($css)) {
    throw new RuntimeException('offer owner initials sources unavailable');
}

foreach (['owner.name owner_name', 'LEFT JOIN users owner ON owner.id=o.created_by'] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('offer owner query missing: '.$needle);
    }
}
foreach (['$ownerInitials', 'wc-owner-avatar', 'uk-tooltip', '<th>Inhaber</th>'] as $needle) {
    if (!str_contains($view, $needle)) {
        throw new RuntimeException('offer owner presentation missing: '.$needle);
    }
}
if (!str_contains($css, '.wc-owner-avatar')) {
    throw new RuntimeException('offer owner avatar styling missing');
}
$index = file_get_contents($root.'/public/index.php');
if (!is_string($index) || !str_contains($index, 'customerOfferOwnerInitials') || !str_contains($index, 'owner.name AS owner_name') || !str_contains($index, 'customer-tab-panel-offers')) {
    throw new RuntimeException('customer offer tab owner initials missing');
}

fwrite(STDOUT, "offer owner initials test passed\n");
