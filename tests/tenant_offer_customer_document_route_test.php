<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$path=getenv('TENANT_OFFER_CUSTOMER_DOCUMENT_ROUTES_PATH') ?: dirname(__DIR__).'/app/Http/routes.php';
$router=require $path;
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$route=$routes['GET']['/system/offers/customer-document-download']??null;
if (!is_array($route)
    || ($route['handler']??null)!==[App\Http\Controller\TenantOfferCustomerDocumentController::class,'download']
    || ($route['access']??null)!=='offers.view'
    || ($route['tenantReady']??false)!==true) {
    throw new RuntimeException('Customer document route is not tenant-bound');
}
echo "Offer customer document route: handler, global right and tenant boundary passed.\n";
