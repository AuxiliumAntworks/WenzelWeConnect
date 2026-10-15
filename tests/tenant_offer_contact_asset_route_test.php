<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$path=getenv('TENANT_OFFER_CONTACT_ASSET_ROUTES_PATH') ?: dirname(__DIR__).'/app/Http/routes.php';
$router=require $path;
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$route=$routes['GET']['/system/offers/contact-asset']??null;
if (!is_array($route)
    || ($route['handler']??null)!==[App\Http\Controller\TenantOfferContactAssetController::class,'open']
    || ($route['access']??null)!=='offers.view'
    || ($route['tenantReady']??false)!==true) throw new RuntimeException('Contact asset route is not tenant-bound');
echo "Offer contact asset route: handler, existing global right and tenant boundary passed.\n";
