<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
if(!$router instanceof App\Http\Router)throw new RuntimeException('Router missing');
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$cases=[
    ['GET','/system/offers/download-log',App\Http\Controller\TenantOfferDownloadLogController::class,'index','offers.view'],
    ['POST','/system/offers/note-create',App\Http\Controller\TenantOfferNoteController::class,'create','offers.edit'],
    ['POST','/system/offers/blocks-finish-all',App\Http\Controller\TenantOfferBlocksFinishController::class,'finish','offers.edit'],
    ['POST','/system/offers/operational-data',App\Http\Controller\TenantOfferOperationalDataController::class,'update','offers.edit'],
    ['GET','/system/offers/sales-potential',App\Http\Controller\TenantOfferSalesPotentialController::class,'edit',['offers.view','offers.edit','offers.sales_potential']],
    ['POST','/system/offers/sales-potential',App\Http\Controller\TenantOfferSalesPotentialController::class,'edit',['offers.view','offers.edit','offers.sales_potential']],
];
foreach($cases as [$verb,$path,$controller,$method,$permission]){
    $route=$routes[$verb][$path]??null;
    if(!is_array($route)||($route['handler']??null)!==[$controller,$method]
        ||($route['access']??null)!==$permission||($route['tenantReady']??false)!==true){
        throw new RuntimeException("Incorrect tenant offer action route: $verb $path");
    }
}
echo "Tenant offer detail actions: six declarative route bindings, permissions and tenant boundary releases passed.\n";
