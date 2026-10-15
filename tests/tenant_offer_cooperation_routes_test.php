<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/bootstrap.php';

$router=require dirname(__DIR__).'/app/Http/routes.php';
if(!$router instanceof App\Http\Router)throw new RuntimeException('Router missing');
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach([
    ['GET','/system/offers/cooperation-create',App\Http\Controller\TenantOfferCooperationCreateController::class,'create','offers.edit'],
    ['POST','/system/offers/cooperation-create',App\Http\Controller\TenantOfferCooperationCreateController::class,'create','offers.edit'],
    ['GET','/system/offers/cooperation-pdf',App\Http\Controller\TenantOfferCooperationPdfController::class,'open','offers.view'],
    ['POST','/system/offers/cooperation-delete',App\Http\Controller\TenantOfferCooperationController::class,'delete','offers.edit'],
    ['GET','/system/offers/cooperations',App\Http\Controller\TenantOfferCooperationController::class,'index','offers.view'],
] as [$verb,$path,$class,$method,$permission]){
    $route=$routes[$verb][$path]??null;
    if(!is_array($route)||($route['handler']??null)!==[$class,$method]
        ||($route['access']??null)!==$permission||($route['tenantReady']??false)!==true){
        throw new RuntimeException("Incorrect tenant cooperation route: $verb $path");
    }
}
echo "Tenant cooperation routes: five declarative handlers, permissions and tenant boundary releases passed.\n";
