<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=file_get_contents($root.'/app/Http/routes.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)){throw new RuntimeException('offer settings sources unavailable');}
$freightNoticeView=file_get_contents($root.'/app/Views/settings/offer-scoped-freight-notice.php');
if(!is_string($freightNoticeView)||!str_contains($freightNoticeView,'\\page_start(')||!str_contains($freightNoticeView,'\\page_end();')||!str_contains($freightNoticeView,'wc-actionbar')){throw new RuntimeException('offer-scoped freight notice must use the complete new page structure');}
$zoneImportView=file_get_contents($root.'/app/Views/settings/zone-model-import.php');
if(!is_string($zoneImportView)||!str_contains($zoneImportView,'\\page_start(')||!str_contains($zoneImportView,'\\page_end();')||!str_contains($zoneImportView,'wc-table')){throw new RuntimeException('zone model import must use the complete new page structure');}
$expected=[
    "\$router->get('/admin/settings/offers', [OfferSettingsController::class, 'index'], 'offers.templates');",
    "\$router->get('/admin/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');",
    "\$router->post('/admin/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');",
    "\$router->get('/admin/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');",
    "\$router->post('/admin/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');",
    "\$router->get('/admin/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');",
    "\$router->post('/admin/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');",
    "\$router->get('/admin/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');",
    "\$router->post('/admin/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');",
    "\$router->get('/admin/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.view');",
    "\$router->post('/admin/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.edit');",
    "\$router->get('/admin/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');",
    "\$router->post('/admin/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');",
    "\$router->get('/admin/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');",
    "\$router->post('/admin/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');",
    "\$router->get('/admin/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');",
    "\$router->post('/admin/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');",
    "\$router->get('/admin/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');",
    "\$router->post('/admin/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');",
    "\$router->get('/admin/settings/freight-costs', [OfferSettingsController::class, 'freightCosts'], 'offers.tariffs');",
    "\$router->get('/admin/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates');",
    "\$router->post('/admin/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates');",
    "\$router->get('/admin/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');",
    "\$router->post('/admin/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');",
    "\$router->get('/admin/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.view');",
    "\$router->post('/admin/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.edit');",
    "\$router->get('/admin/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');",
    "\$router->post('/admin/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');",
];
foreach($expected as $route){if(!str_contains($routes,$route)){throw new RuntimeException('declarative settings route missing: '.$route);}}
foreach(['public function index(): string','public function weightClasses(): void','public function countryRegions(): void','public function globalVariables(): void','public function warehouseLogistics(): void','public function offerValidation(): void','public function packageSizes(): void','public function sectors(): void','public function serviceCategories(): void','public function offerStatuses(): void','public function freightCosts(): never','public function textTemplates(): void','public function intermodalTerminals(): void','public function offerStructure(): void','public function zoneModels(): void',"render('settings/offers'","render('settings/weight-classes'","render('settings/country-regions'","render('settings/global-variables'","render('settings/warehouse-logistics'","render('settings/offer-validation'","render('settings/package-sizes'","render('settings/code-catalog'","render('settings/offer-statuses'","render('settings/text-templates'","render('settings/intermodal-terminals'","render('settings/offer-structure'","render('settings/zone-models'"] as $needle){if(!str_contains($controller,$needle)){throw new RuntimeException('new settings implementation missing: '.$needle);}}

foreach([
    "\$router->get('/admin/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/admin/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/admin/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');",
    "\$router->get('/admin/settings/zone-model-import', [OfferSettingsController::class, 'zoneModelImport'], 'offers.tariffs');",
] as $needle){if(!str_contains($routes,$needle)){throw new RuntimeException('global freight matrix endpoint must be read-only notice: '.$needle);}}

if(!str_contains($controller,"public function freightCosts(): never")||!str_contains($controller,"redirect('/admin/settings/offers')")||str_contains($controller,"render('settings/freight-costs'")){throw new RuntimeException('removed freight costs page must only redirect to offer settings');}
foreach(['app/Services/OfferBlockCatalogActionService.php','app/Services/OfferBlockCatalogDataService.php','app/Views/settings/blocks.php'] as $relative){if(!is_file($root.'/'.$relative)){throw new RuntimeException('block catalog component missing: '.$relative);}}
if(!str_contains($controller,'public function blocks(): void')||!str_contains($controller,'new OfferBlockCatalogActionService()')||!str_contains($controller,'new OfferBlockCatalogDataService()')){throw new RuntimeException('block catalog must be handled by controller and services');}
if(is_string($legacy)&&str_contains($legacy,'function wenzel_offer_blocks_settings_dispatch')){throw new RuntimeException('legacy block catalog dispatcher must be removed');}
foreach([
    "if (\$path === '/admin/settings/offer-validation')",
    "if (\$path === '/admin/settings/offer-structure')",
    "if (\$path === '/admin/settings/country-regions')",
    "if (\$path === '/admin/settings/weight-classes')",
    "if (\$path === '/admin/settings/offers')",
    "if (\$path === '/admin/settings/offer-statuses')",
] as $legacyRouteBlock){if(is_string($legacy)&&str_contains($legacy,$legacyRouteBlock)){throw new RuntimeException('duplicate legacy settings route block must be removed: '.$legacyRouteBlock);}}
echo "offer settings new structure test passed\n";
