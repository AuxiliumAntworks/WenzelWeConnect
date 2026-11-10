<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=file_get_contents(getenv('TENANT_OFFER_CONTACT_ASSET_ROUTES_PATH') ?: $root.'/app/Http/routes.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$tenantLookup=file_get_contents($root.'/app/Http/Controller/TenantOfferLookupController.php');$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)||!is_string($tenantLookup)||!is_string($legacy)){throw new RuntimeException('offer route sources unavailable');}
$expected=[
];
foreach($expected as $path=>[$verb,$method,$permission]){
    $declaration="\$router->{$verb}('{$path}', [OfferController::class, '{$method}'], '{$permission}');";
    if(!str_contains($routes,$declaration)){throw new RuntimeException("route missing: {$path}");}
    if(!str_contains($controller,"public function {$method}(): void")){throw new RuntimeException("controller method missing: {$method}");}
}
// Paket C-II-b1 (W3): contact creation from the offer is open in the tenant path behind its own tenant check.
if(!str_contains($routes,"\$router->post('/system/offers/customer-contact/create', [OfferController::class, 'customerContactCreate'], 'offers.edit', tenantReady: true);")||!str_contains($controller,'public function customerContactCreate(): void'))throw new RuntimeException('route missing: /system/offers/customer-contact/create');
if(!str_contains($routes,"\$router->post('/system/offers/price-requests/unlock', [OfferController::class, 'priceRequestUnlock'], 'offers.edit', tenantReady: true);")||!str_contains($controller,'public function priceRequestUnlock(): void'))throw new RuntimeException('route missing: /system/offers/price-requests/unlock');
if(!str_contains($routes,"\$router->get('/system/offers/contact-asset', [\\App\\Http\\Controller\\TenantOfferContactAssetController::class, 'open'], 'offers.view', tenantReady: true);"))throw new RuntimeException('tenant contact asset route missing');
if(!str_contains($routes,"\$router->get('/system/offers/customer-internal-note', [\\App\\Http\\Controller\\TenantOfferLookupController::class, 'note'], 'customers.view', tenantReady: true);"))throw new RuntimeException('tenant customer note route missing');
if(!str_contains($tenantLookup,'public function note(): ?string'))throw new RuntimeException('tenant customer note handler missing');
foreach([
    '/system/offers/blocks-finish-all'=>['post','TenantOfferBlocksFinishController','finish','offers.edit'],
    '/system/offers/cooperation-delete'=>['post','TenantOfferCooperationController','delete','offers.edit'],
    '/system/offers/cooperation-pdf'=>['get','TenantOfferCooperationPdfController','open','offers.view'],
] as $path=>[$verb,$class,$method,$permission]){
    $declaration="\$router->{$verb}('{$path}', [\\App\\Http\\Controller\\{$class}::class, '{$method}'], '{$permission}', tenantReady: true);";
    if(!str_contains($routes,$declaration))throw new RuntimeException("tenant cooperation route missing: {$path}");
}
foreach(['/system/offers/blocks-finish-all','/system/offers/contact-asset','/system/offers/cooperation-delete','/system/offers/cooperation-pdf','/system/offers/customer-contact/create','/system/offers/customer-internal-note','/system/offers/price-requests/unlock'] as $path){
    if(str_contains($legacy,"if (\$path === '{$path}'")){throw new RuntimeException("legacy route remains: {$path}");}
}
echo "remaining direct offer routes test passed\n";
