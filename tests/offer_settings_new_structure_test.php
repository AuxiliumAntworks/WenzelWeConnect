<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=file_get_contents($root.'/app/Http/routes.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)){throw new RuntimeException('offer settings sources unavailable');}
$freightImportService=file_get_contents($root.'/app/Services/FreightMatrixImportService.php');
if(!is_string($freightImportService)||substr_count($freightImportService,"method_exists(\$pdo, 'withoutAudit')")<3){throw new RuntimeException('freight matrix create, import and copy operations must be audit-safe');}
$freightNoticeView=file_get_contents($root.'/app/Views/settings/offer-scoped-freight-notice.php');
if(!is_string($freightNoticeView)||!str_contains($freightNoticeView,'\\page_start(')||!str_contains($freightNoticeView,'\\page_end();')||!str_contains($freightNoticeView,'wc-actionbar')){throw new RuntimeException('offer-scoped freight notice must use the complete new page structure');}
$zoneImportView=file_get_contents($root.'/app/Views/settings/zone-model-import.php');
if(!is_string($zoneImportView)||!str_contains($zoneImportView,'\\page_start(')||!str_contains($zoneImportView,'\\page_end();')||!str_contains($zoneImportView,'wc-table')){throw new RuntimeException('zone model import must use the complete new page structure');}
$expected=[
    "\$router->get('/system/settings/offers', [OfferSettingsController::class, 'index'], 'offers.templates', tenantReady: true);",
    "\$router->get('/system/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');",
    "\$router->post('/system/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');",
    "\$router->get('/system/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');",
    "\$router->post('/system/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');",
    "\$router->get('/system/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');",
    "\$router->post('/system/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');",
    "\$router->get('/system/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');",
    "\$router->post('/system/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');",
    "\$router->get('/system/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.view');",
    "\$router->post('/system/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.edit');",
    "\$router->get('/system/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');",
    "\$router->post('/system/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');",
    "\$router->get('/system/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');",
    "\$router->post('/system/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');",
    "\$router->get('/system/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');",
    "\$router->post('/system/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');",
    "\$router->get('/system/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');",
    "\$router->post('/system/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');",
    "\$router->get('/system/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->post('/system/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    // Paket C-II-c1 (T5): tenant-ready behind TenantOfferTemplateMaintenance.
    "\$router->get('/system/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates', tenantReady: true);",
    "\$router->post('/system/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates', tenantReady: true);",
    "\$router->get('/system/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');",
    "\$router->post('/system/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');",
    "\$router->get('/system/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.view');",
    "\$router->post('/system/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.edit');",
    "\$router->get('/system/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');",
    "\$router->post('/system/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');",
];
foreach($expected as $route){if(!str_contains($routes,$route)){throw new RuntimeException('declarative settings route missing: '.$route);}}
foreach(['public function index(): string','public function weightClasses(): void','public function countryRegions(): void','public function globalVariables(): void','public function warehouseLogistics(): void','public function offerValidation(): void','public function packageSizes(): void','public function sectors(): void','public function serviceCategories(): void','public function offerStatuses(): void','public function textTemplates(): void','public function intermodalTerminals(): void','public function offerStructure(): void','public function zoneModels(): void',"render('settings/offers'","render('settings/weight-classes'","render('settings/country-regions'","render('settings/global-variables'","render('settings/warehouse-logistics'","render('settings/offer-validation'","render('settings/package-sizes'","render('settings/code-catalog'","render('settings/offer-statuses'","render('settings/text-templates'","render('settings/intermodal-terminals'","render('settings/offer-structure'","render('settings/zone-models'"] as $needle){if(!str_contains($controller,$needle)){throw new RuntimeException('new settings implementation missing: '.$needle);}}

foreach([
    "\$router->get('/system/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/system/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/system/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/system/settings/zone-model-import', [OfferSettingsController::class, 'zoneModelImport'], 'offers.tariffs');",
] as $needle){if(!str_contains($routes,$needle)){throw new RuntimeException('global freight matrix endpoint must be read-only notice: '.$needle);}}

if(str_contains($controller,"public function freightCosts()")||str_contains($controller,"render('settings/freight-costs'")){throw new RuntimeException('removed global freight costs page must not have a dedicated controller implementation');}
foreach(['app/Services/OfferBlockCatalogActionService.php','app/Services/OfferBlockCatalogDataService.php','app/Views/settings/blocks.php'] as $relative){if(!is_file($root.'/'.$relative)){throw new RuntimeException('block catalog component missing: '.$relative);}}
if(!is_file($root.'/app/Services/FreightMatrixImportService.php')){throw new RuntimeException('freight matrix import service missing');}
if(is_string($legacy)&&str_contains($legacy,'function wenzel_import_freight_matrix_schema(')){throw new RuntimeException('freight matrix import must not remain a global public/index.php function');}
if(!str_contains($controller,'new FreightMatrixImportService()')){throw new RuntimeException('settings matrix import must use FreightMatrixImportService');}
if(!str_contains($controller,'public function blocks(): void')||!str_contains($controller,'new OfferBlockCatalogActionService()')||!str_contains($controller,'new OfferBlockCatalogDataService()')){throw new RuntimeException('block catalog must be handled by controller and services');}
if(is_string($legacy)&&str_contains($legacy,'function wenzel_offer_blocks_settings_dispatch')){throw new RuntimeException('legacy block catalog dispatcher must be removed');}
foreach([
    "if (\$path === '/system/settings/offer-validation')",
    "if (\$path === '/system/settings/offer-structure')",
    "if (\$path === '/system/settings/country-regions')",
    "if (\$path === '/system/settings/weight-classes')",
    "if (\$path === '/system/settings/offers')",
    "if (\$path === '/system/settings/offer-statuses')",
    "if (\$path === '/system/settings/freight-import')",
    "if (\$path === '/system/settings/freight-costs')",
] as $legacyRouteBlock){if(is_string($legacy)&&str_contains($legacy,$legacyRouteBlock)){throw new RuntimeException('duplicate legacy settings route block must be removed: '.$legacyRouteBlock);}}
foreach([
    'Legacy central freight import; matrices are offer-scoped.',
    'Legacy global freight matrix administration; matrices are offer-scoped.',
    'Importdaten finalisieren',
    'Frachtkosten neu gedacht',
] as $removedFreightUi){if(is_string($legacy)&&str_contains($legacy,$removedFreightUi)){throw new RuntimeException('removed global freight matrix UI must not remain in public/index.php: '.$removedFreightUi);}}
foreach([
    'function wenzel_import_parse_file(',
    'function wenzel_import_zone_model_candidates(',
    'function wenzel_import_validate_selected_zone_model(',
    'function wenzel_import_find_matching_zone_model(',
    'function wenzel_import_weight_label(',
    'function wenzel_import_create_tariff_from_payload(',
    'function wenzel_import_parse_csv_text(',
    'function wenzel_import_xlsx_column_index(',
    'function wenzel_import_read_xlsx_rows(',
    'function wenzel_import_parse_excel_rows(',
    'function wenzel_import_parse_price(',
    'function wenzel_import_insert_id(',
    'function wenzel_offer_create_freight_import_set(',
    'function wenzel_matrix_import_preview_schema(',
    'function wenzel_matrix_import_input_from_request(',
    'function wenzel_copy_freight_tariff_matrix(',
] as $removedFreightHelper){if(is_string($legacy)&&str_contains($legacy,$removedFreightHelper)){throw new RuntimeException('unused global freight import helper must be removed: '.$removedFreightHelper);}}
echo "offer settings new structure test passed\n";
