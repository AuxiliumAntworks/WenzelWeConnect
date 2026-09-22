<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
function routeCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
foreach([['GET','/system/offers'],['POST','/system/offers/edit'],['GET','/system/offers/statistik/kunden.xlsx'],['POST','/system/offers/comment-create']] as [$method,$path])routeCheck($routes[$method][$path]['tenantReady']===true,'Audited route missing');
foreach([['GET','/system/offers/pdf'],['GET','/system/offers/send-mail'],['POST','/system/offers/block-edit']] as [$method,$path])routeCheck($routes[$method][$path]['tenantReady']===false,'Legacy route released');
$router->get('/system/offers/new-unreviewed',static fn()=>'',App\Http\Router::LOGIN);
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
routeCheck($routes['GET']['/system/offers/new-unreviewed']['tenantReady']===false,'New routes must default to closed');
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
ob_start();$denied=App\Http\TenantOfferRouteBoundary::enforce('GET','/system/offers/new-unreviewed',false);ob_end_clean();
routeCheck(!$denied&&http_response_code()===403,'Unreviewed route not denied');
routeCheck(App\Http\TenantOfferRouteBoundary::enforce('HEAD','/system/offers',$routes['GET']['/system/offers']['tenantReady']),'HEAD does not inherit read policy');
try{App\Tenancy\LegacyOfferAccess::requireLegacy();throw new RuntimeException('Direct service bypass');}catch(DomainException){}
try{App\Tenancy\LegacyOfferAccess::requireContext(null);throw new RuntimeException('Missing context accepted');}catch(DomainException){}
App\Tenancy\LegacyOfferAccess::requireContext(1);
$_ENV['TENANT_OFFER_READS']='0';App\Tenancy\LegacyOfferAccess::requireLegacy();
echo "Route metadata: reviewed paths, closed defaults, HEAD inheritance and direct legacy-service gates passed.\n";
