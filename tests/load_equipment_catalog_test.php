<?php

declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';

use App\Services\LoadEquipmentCatalogService;

$categories = LoadEquipmentCatalogService::normalizeCategoryCodes([
    'sea_freight', 'general_cargo', 'sea_freight', 'invalid', '',
]);
if ($categories !== ['sea_freight', 'general_cargo']) {
    throw new RuntimeException('Lademittel-Mehrfachkategorien werden nicht sicher normalisiert.');
}

$options = LoadEquipmentCatalogService::normalizeOptions([
    ['code'=>'sea_20_dc', 'name'=>'20 ft Dry Container', 'short_label'=>'20 ft DC', 'category_codes'=>['sea_freight']],
    ['code'=>'sea_40_dc', 'name'=>'40 ft Dry Container', 'short_label'=>'', 'category_codes'=>['sea_freight']],
    ['code'=>'', 'name'=>'Ungültig'],
]);
if (count($options) !== 2 || ($options[0]['code'] ?? '') !== 'SEA_20_DC' || ($options[0]['label'] ?? '') !== '20 ft DC' || ($options[1]['label'] ?? '') !== '40 ft Dry Container') {
    throw new RuntimeException('Lademitteloptionen werden nicht korrekt normalisiert.');
}

$defaults = LoadEquipmentCatalogService::defaultSeaFreightOptions();
foreach (['SEA_20_DC', 'SEA_40_DC', 'SEA_40_HC', 'SEA_45_HC', 'SEA_20_REEFER', 'SEA_40_OPEN_TOP', 'SEA_40_FLAT_RACK'] as $code) {
    if (!in_array($code, array_column($defaults, 'code'), true)) {
        throw new RuntimeException('Standard-Seefracht-Lademittel fehlt: '.$code);
    }
}

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/307_load_equipment_categories.sql');
$view = (string)file_get_contents($root.'/app/Views/settings/package-sizes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$offerController = (string)file_get_contents($root.'/app/Http/Controller/OfferController.php');
$blockSave = (string)file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');

foreach (['category_codes_json', 'SEA_20_DC', 'SEA_40_HC', '["sea_freight"]'] as $needle) {
    if (!str_contains($migration, $needle)) { throw new RuntimeException('Lademittel-Migration fehlt: '.$needle); }
}
foreach (['name="category_codes[]"', 'Mehrfachauswahl möglich', 'w-load-equipment-tags'] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('Lademittel-Kategorieverwaltung fehlt: '.$needle); }
}
if (!str_contains($controller, 'new LoadEquipmentCatalogService()') || str_contains($controller, 'UPDATE freight_pallet_types SET code=:code')) {
    throw new RuntimeException('Lademittel-Fachlogik wurde nicht aus dem Controller ausgelagert.');
}
foreach ([$offerController, $blockSave] as $source) {
    if (!str_contains($source, "LoadEquipmentCatalogService::optionsForCategory(\$pdo, 'sea_freight')")) {
        throw new RuntimeException('Der Seefracht-Editor verwendet den kategorisierten Lademittelkatalog nicht durchgängig.');
    }
}

echo "load equipment catalog test passed\n";
