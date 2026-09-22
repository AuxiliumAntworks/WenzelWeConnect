<?php
declare(strict_types=1);

$controller = file_get_contents(__DIR__.'/../app/Http/Controller/OfferController.php');
$service = file_get_contents(__DIR__.'/../app/Services/OfferOperationalDataService.php');
$view = file_get_contents(__DIR__.'/../app/Views/offers/external-orders.php');
$routes = file_get_contents(__DIR__.'/../app/Http/routes.php');
$migration = file_get_contents(__DIR__.'/../_database/migrations/303_offer_shippingnet_order_number.sql');
$assignments = file_get_contents(__DIR__.'/../app/Services/OfferContactAssignmentService.php');

foreach ([$controller, $service, $view, $routes, $migration, $assignments] as $source) {
    if (!is_string($source)) { throw new RuntimeException('Offer operational data source unavailable'); }
}
foreach (['operationalDataUpdate', 'OfferOperationalDataService', 'Audit::change'] as $needle) {
    if (!str_contains($controller, $needle)) { throw new RuntimeException('Operational controller incomplete: '.$needle); }
}
foreach (['maxlength="100"', 'Externe Auftragsnummer', 'OfferExternalOrderService::SYSTEMS', 'order_action', 'entfernen', 'Hinzufügen'] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('Offer detail output incomplete: '.$needle); }
}
if (!str_contains($controller, 'OfferSpotDispatcherService::recipients') || !str_contains($assignments, "['processor','sales','dispatcher','contact','signature']")) {
    throw new RuntimeException('Dispatcher display must support contact assignments and the daily-price user fallback');
}
if (!str_contains($routes, "'/system/offers/operational-data'") || !str_contains($routes, "'offers.edit'")) {
    throw new RuntimeException('Operational save route must require offers.edit');
}
if (!str_contains($migration, 'shippingnet_order_number VARCHAR(100)')) {
    throw new RuntimeException('Shipping.net order number migration missing');
}

echo "offer operational data test passed\n";
