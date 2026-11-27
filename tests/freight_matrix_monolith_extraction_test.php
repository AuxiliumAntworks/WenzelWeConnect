<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$front=(string)file_get_contents($root.'/public/index.php');
$controller=(string)file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$importService=(string)file_get_contents($root.'/app/Services/FreightMatrixImportService.php');
$freightSaveService=(string)file_get_contents($root.'/app/Services/OfferFreightSaveService.php');

foreach([
    'app/Services/FreightMatrixParser.php',
    'app/Services/ZoneModelService.php',
    'app/Services/FreightMatrixCatalogService.php',
    'app/Services/FreightMatrixExportService.php',
    'app/Views/FreightMatrixReadinessView.php',
    'app/Views/settings/tariff-matrix-index.php',
    'app/Views/settings/tariff-matrix-preview.php',
    'app/Views/settings/tariff-matrix-preview-error.php',
] as $relative){
    if(!is_file($root.'/'.$relative))throw new RuntimeException('Extrahierter Frachtmatrix-Baustein fehlt: '.$relative);
}

foreach([
    'function wenzel_matrix_',
    'function wenzel_import_',
    'function wenzel_zone_model',
    'function wenzel_ensure_zone_model',
    'function wenzel_xlsx_',
    'function wenzel_validate_freight_matrix_import_schema',
    'function freight_tariff_',
    'function freight_sync_country_zones_to_',
    'function require_freight_tariff_ready',
] as $legacy){
    if(str_contains($front,$legacy))throw new RuntimeException('Frachtmatrix-Altlogik im Frontcontroller gefunden: '.$legacy);
}

foreach([
    'FreightMatrixImportSelection::validate',
    'ZoneModelService::payloadFromValidation',
    "render('settings/tariff-matrix-index'",
    "render('settings/tariff-matrix-preview'",
] as $needle){
    if(!str_contains($controller,$needle))throw new RuntimeException('Frachtmatrix-Controller nicht vollständig umgestellt: '.$needle);
}
foreach(['FreightMatrixImportSelection::validate','FreightMatrixOwnership::storeZoneInfo','FreightMatrixCatalogService::sortRowsByLabel'] as $needle){
    if(!str_contains($importService,$needle)&&!str_contains($freightSaveService,$needle))throw new RuntimeException('Frachtmatrix-Serviceaufruf fehlt: '.$needle);
}

echo "freight matrix monolith extraction test passed\n";
