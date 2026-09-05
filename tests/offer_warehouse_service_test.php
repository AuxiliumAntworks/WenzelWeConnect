<?php
declare(strict_types=1);

require __DIR__.'/support/offer_warehouse_bootstrap.php';

use App\Services\OfferWarehouseCatalogService as Catalog;
use App\Services\OfferWarehouseService as Warehouse;
use App\Views\OfferWarehouseRenderer as Renderer;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

$assert(Catalog::locations() === ['Lager Werndorf'], 'Default warehouse location lost.');
$parsed = Catalog::locationRowsFromText("# Kommentar\n Werndorf | orders@example.test | Lagerteam\nwerndorf | duplicate@example.test\nGraz | graz@example.test\n");
$assert(count($parsed) === 2 && $parsed[0]['order_email'] === 'orders@example.test', 'Location deduplication changed.');
Catalog::saveSettings([
    'locations' => "Werndorf | orders@example.test | Lagerteam\nGraz | graz@example.test",
    'services' => "  Entladen  \n\nPrüfen\n",
    'module_types_text' => '', 'unit_options_text' => '', 'storage_types_text' => '',
]);
$assert(count($GLOBALS['warehouseTestWrites']) === 5, 'Settings save omitted a catalog.');
$assert(Catalog::services() === ['Entladen', 'Prüfen'], 'Service catalog was not normalized.');
$assert(Catalog::locationByName(' WERNDORF ') === $parsed[0], 'Case-insensitive location lookup failed.');
$viewData = Catalog::settingsViewData();
$assert($viewData['locationsText'] === "Werndorf | orders@example.test | Lagerteam\nGraz | graz@example.test", 'Settings round-trip lost order mailbox data.');
$assert(str_contains($viewData['unitOptionsText'], 'per_month_per_sqm'), 'Default unit catalog missing.');

foreach (['pro Monat je m2' => 'per_month_per_sqm', 'per_month' => 'per_month_per_loading_unit', 'je Tag je Tonne' => 'per_day_per_ton', 'pauschal' => 'flat'] as $input => $expected) {
    $assert(Catalog::normalizeModuleUnit('storage', $input) === $expected, 'Legacy storage unit changed: '.$input);
}
$assert(Catalog::normalizeStorageType('Hallenlager') === 'Blocklager', 'Legacy storage type changed.');
$assert(Catalog::normalizeStorageType('Außenlager') === 'Freigelände', 'Outdoor storage alias changed.');
$module = Warehouse::normalizeModule([
    'type' => 'storage', 'title' => 'Einlagern', 'price' => " 1\xc2\xa0234,50 ",
    'price_unit' => 'per_month', 'notes' => 'Trocken lagern', 'active' => '0',
]);
$assert($module['price_value'] === '1234,50' && $module['unit'] === 'per_month_per_loading_unit', 'Stored price/unit changed.');
$assert($module['title'] === 'Lagerkosten' && !$module['is_active'], 'Default title or inactive state changed.');
$assert(Warehouse::normalizeModule(array_replace($module, ['title' => 'Individueller Vertrag']))['title'] === 'Individueller Vertrag', 'Custom title overwritten.');

$legacy = ['lagerlogistik' => ['warehouse_data' => [
    'site' => 'Werndorf', 'area_type' => 'Halle', 'quantity' => '24',
    'area_unit' => 'Paletten', 'cost_value' => '12,50',
    'inbound_details' => 'Entladen', 'inbound_cost_value' => '7,00', 'inbound_cost_mode' => 'operation',
    'outbound_by' => 'Lagerteam', 'outbound_details' => 'Bereitstellen', 'outbound_cost_value' => '9,00',
    'included_services' => 'Etikettieren;Kontrollieren', 'availability_date' => '2026-10-01',
]]];
$effective = Warehouse::effectiveData($legacy);
$assert(count($effective['warehouse_modules']) === 5, 'Nested legacy modules were lost.');
$assert($effective['warehouse_location'] === 'Werndorf' && $effective['warehouse_order_email'] === 'orders@example.test', 'Legacy location/mailbox lost.');
$assert($effective['warehouse_modules'][0]['price_value'] === '12,50' && $effective['warehouse_modules'][0]['quantity'] === '24', 'Legacy storage prices changed.');
$assert($effective['warehouse_modules'][1]['unit'] === 'per_operation', 'Legacy operation unit lost.');
$assert($effective['warehouse_modules'][2]['description'] === 'Lagerteam – Bereitstellen', 'Outbound description lost.');
$assert(Warehouse::effectiveData(['warehouse' => $effective]) == $effective, 'Canonical stored data is not stable.');

$_POST = ['warehouse_location' => 'Ambient request must not be read'];
$ambient = $_POST;
$posted = Warehouse::dataFromPost([
    'warehouse_location' => 'Graz', 'warehouse_notes' => 'Neuer Hinweis',
    'warehouse_module_type' => [2 => 'storage', 5 => 'inbound'],
    'warehouse_module_title' => [2 => 'Sondervertrag'],
    'warehouse_module_price_value' => [2 => '0', 5 => '8,75'],
    'warehouse_module_unit' => [2 => 'pro Monat je m2', 5 => 'per_ton'],
    'warehouse_module_quantity' => [2 => '42'],
], $effective);
$assert($_POST === $ambient, 'Warehouse parser modified request globals.');
$assert($posted['warehouse_order_email'] === 'graz@example.test' && $posted['warehouse_order_email_name'] === 'Auftragsbuchung Graz', 'Location change did not pick correct booking mailbox.');
$assert($posted['warehouse_modules'][0]['price_value'] === '0' && $posted['warehouse_modules'][1]['price_value'] === '8,75', 'Sparse form indices or zero price lost.');
$assert($posted['warehouse_modules'][0]['unit'] === 'per_month_per_sqm', 'Posted unit normalization failed.');
$assert($posted['warehouse_available_from'] === '2026-10-01', 'Partial save erased availability.');
$partial = Warehouse::dataFromPost(['warehouse_notes' => 'Nur Hinweis'], $posted);
$assert($partial['warehouse_modules'] === $posted['warehouse_modules'], 'Partial save erased existing modules.');
$stored = json_decode(json_encode(['editor' => 'warehouse_logistics', 'warehouse' => $posted], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
$assert(Warehouse::effectiveData($stored) == $posted, 'JSON save/load changed module prices or location.');
$assert(count(Warehouse::dataFromPost([], [])['warehouse_modules']) === 1, 'Empty form lost its initial module.');

// A saved booking mailbox survives catalog changes when viewing an old offer.
$GLOBALS['warehouseTestSettings']['warehouse_logistics_locations_json'] = '[{"name":"Graz","order_email":"changed@example.test"}]';
$assert(Warehouse::effectiveData($stored)['warehouse_order_email'] === 'graz@example.test', 'Viewing an offer overwrote its saved mailbox.');

// Custom module/unit/storage catalogs remain usable alongside legacy aliases.
Catalog::saveSettings([
    'locations' => 'Graz', 'services' => '',
    'module_types_text' => 'custom | Sondermodul | Eigener Hinweis',
    'unit_options_text' => 'custom | per_box | je Kiste',
    'storage_types_text' => 'Kühllager | Gekühlt',
]);
$custom = Warehouse::normalizeModule(['type' => 'custom', 'unit' => 'per_box', 'price_value' => '4,95', 'storage_type' => 'Kühllager']);
$assert($custom['unit'] === 'per_box' && $custom['title'] === 'Sondermodul' && $custom['storage_type'] === 'Kühllager', 'Custom catalog normalization failed.');
$assert(Catalog::moduleUnitLabel('custom', 'per_box') === 'je Kiste', 'Custom unit label lost.');

echo "offer warehouse service test passed\n";
