<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$path=getenv('TENANT_OFFER_SOURCE_MAIL_ROUTES_PATH') ?: dirname(__DIR__).'/app/Http/routes.php';
$router=require $path;
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$route=$routes['GET']['/system/offers/source-mail-download']??null;
if (!is_array($route)
    || ($route['handler']??null)!==[App\Http\Controller\TenantOfferSourceMailController::class,'download']
    || ($route['access']??null)!=='offers.view'
    || ($route['tenantReady']??false)!==true) {
    throw new RuntimeException('Originalmail route is not tenant-bound');
}
echo "Offer source mail route: handler, existing global right and tenant boundary passed.\n";
