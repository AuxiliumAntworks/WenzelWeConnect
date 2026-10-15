<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$path=getenv('TENANT_OFFER_RELATED_DOCUMENT_DELETE_ROUTES_PATH') ?: dirname(__DIR__).'/app/Http/routes.php';
$router=require $path;
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$route=$routes['POST']['/system/offers/related-document-delete']??null;
if (!is_array($route)
    || ($route['handler']??null)!==[App\Http\Controller\TenantOfferRelatedDocumentDeleteController::class,'delete']
    || ($route['access']??null)!=='offers.edit'
    || ($route['tenantReady']??false)!==true) {
    throw new RuntimeException('Related document delete route is not tenant-bound');
}
echo "Offer related document delete route: handler, global right and tenant boundary passed.\n";
