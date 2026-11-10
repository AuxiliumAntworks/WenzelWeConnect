<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
function routeCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
foreach([['GET','/system/offers'],['POST','/system/offers/edit'],['GET','/system/offers/statistik/kunden.xlsx'],['POST','/system/offers/comment-create'],['GET','/system/offers/pdf'],['GET','/system/offers/pdf-download'],['GET','/system/offers/approval/pdf'],['POST','/system/offers/approval/request'],['POST','/system/offers/approval/approve'],['POST','/system/offers/approval/reject'],['GET','/system/offers/send-mail'],['POST','/system/offers/send-mail'],['POST','/system/offers/send-mail/reconcile'],['GET','/system/offers/send-link-mail'],['POST','/system/offers/send-link-mail'],['POST','/system/offers/send-link-mail/deliver'],['POST','/system/offers/send-link-mail/reconcile'],['POST','/angebot/access']] as [$method,$path])routeCheck($routes[$method][$path]['tenantReady']===true,'Audited route missing');
foreach([['GET','/system/offers/send-internal-mail'],['POST','/system/offers/send-internal-mail'],['POST','/system/offers/send-internal-mail/reconcile']] as [$method,$path])routeCheck($routes[$method][$path]['tenantReady']===true&&$routes[$method][$path]['handler'][0]===App\Http\Controller\TenantOfferInternalDeliveryController::class,'Internal delivery route not tenant ready');
// Paket C-II-b2: price request routes open behind TenantPriceRequestAccess (request tenant + price request rights).
foreach($routes as $method=>$list)foreach($list as $path=>$route)if(str_starts_with($path,'/system/offers/price-requests'))routeCheck($route['tenantReady']===true,'Price request route not released: '.$path);
foreach(['app/Services/OfferPriceRequestService.php'=>12,'app/Http/Controller/PriceRequestConversationController.php'=>2] as $file=>$min)routeCheck(substr_count((string)file_get_contents(dirname(__DIR__).'/'.$file),'TenantPriceRequestAccess::')>=$min,'Price request gate missing: '.$file);
// Paket C-II-b1: special functions open behind their own tenant checks in the services.
foreach([['GET','/system/offers/reuse-logistics'],['POST','/system/offers/reuse-logistics'],['GET','/system/offers/reuse-logistics-targets'],['GET','/system/offers/customer-contact/create'],['POST','/system/offers/customer-contact/create'],['POST','/system/offers/customer-contact/signature-extract'],['POST','/system/offers/address-ai/extract'],['POST','/system/offers/loading-import/extract']] as [$method,$path])routeCheck($routes[$method][$path]['tenantReady']===true,'Special function not released: '.$path);
foreach(['app/Services/OfferLogisticsReuseService.php'=>'TenantOfferLogisticsReuse::current()','app/Services/OfferCustomerContactCreateService.php'=>'requireCustomerContact(','app/Services/OfferLoadingImportContextService.php'=>'requireBlock(','app/Services/OfferAddressAiContext.php'=>'requireBlock(']as $file=>$needle)routeCheck(str_contains((string)file_get_contents(dirname(__DIR__).'/'.$file),$needle),'Service tenant check missing: '.$file);
routeCheck($routes['POST']['/system/offers/block-edit']['tenantReady']===true&&str_contains((string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/OfferController.php'),'LegacyOfferTenantGate::block($offerId, $blockInstanceId)'),'Block editor released without tenant gate');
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

foreach(['GET'=>['/system/tenders','/system/tenders/show','/system/tenders/create','/system/tenders/edit','/system/tenders/customer-search','/system/tenders/contact-search'],'POST'=>['/system/tenders/create','/system/tenders/edit']] as $verb=>$paths)foreach($paths as $path){
 routeCheck($routes[$verb][$path]['tenantReady']===true,'Tender reviewed route missing');
 routeCheck($routes[$verb][$path]['handler'][0]===App\Http\Controller\TenantTenderController::class,'Tender routed to legacy');
}
foreach(['/system/tenders/note-delete','/system/tenders/portals','/tender/request','/ausschreibung/dokument','/cron/tender-reminders','/cron/tender-portal-reminders','/system/tenders/new-unreviewed'] as $path){
 ob_start();$allowed=App\Http\TenantTenderRouteBoundary::enforce($path,false);ob_end_clean();routeCheck(!$allowed&&http_response_code()===403,'Legacy tender bypass: '.$path);
}
try{App\Tenancy\LegacyTenderAccess::requireLegacy();throw new RuntimeException('Direct legacy tender bypass');}catch(DomainException){}
foreach([['GET','/system/tenders/document-group-download','groupDownload'],['GET','/system/tenders/documents','index'],['GET','/system/tenders/document-download','download'],['POST','/system/tenders/document-upload','upload'],['POST','/system/tenders/document-delete','remove']] as [$verb,$path,$method]){routeCheck($routes[$verb][$path]['tenantReady']===true&&$routes[$verb][$path]['handler']===[App\Http\Controller\TenantTenderDocumentController::class,$method],'Document route not tenant ready');}
foreach([['GET','/system/tenders/requests','index'],['POST','/system/tenders/requests','index'],['GET','/system/tenders/request-people','people']] as [$verb,$path,$method]){routeCheck($routes[$verb][$path]['tenantReady']===true&&$routes[$verb][$path]['handler']===[App\Http\Controller\TenantTenderRequestController::class,$method],'Draft route not tenant ready');}
routeCheck($routes['GET']['/system/tenders/inbox']['tenantReady']===true&&$routes['GET']['/system/tenders/inbox']['handler']===[App\Http\Controller\TenantTenderInboxController::class,'index'],'Inbox route not tenant ready');
routeCheck($routes['GET']['/system/tenders/request-history']['tenantReady']===true&&$routes['GET']['/system/tenders/request-history']['handler']===[App\Http\Controller\TenantTenderRequestHistoryController::class,'index'],'History route not tenant ready');
foreach(['GET','POST'] as $method)routeCheck($routes[$method]['/system/tenders/approval-workflow']['tenantReady']===true&&$routes[$method]['/system/tenders/approval-workflow']['handler']===[App\Http\Controller\TenantTenderApprovalController::class,'index'],'Approval workflow route not tenant ready');
routeCheck($routes['GET']['/system/tenders/approval-check']['tenantReady']===true&&$routes['GET']['/system/tenders/approval-check']['handler']===[App\Http\Controller\TenantTenderApprovalCheckController::class,'index'],'Approval preflight route not tenant ready');
$unusedPdo=new PDO('sqlite::memory:');
foreach([
 fn()=>App\Services\TenderWriteService::create($unusedPdo,[],1),
 fn()=>App\Services\TenderWriteService::update($unusedPdo,[],1,[]),
 fn()=>App\Services\TenderRepository::full($unusedPdo,1),
 fn()=>App\Services\TenderMailService::sendPriceRequestMail($unusedPdo,1),
 fn()=>App\Services\TenderMailService::sendPriceRequestInfoMails($unusedPdo,1,1,[]),
 fn()=>App\Services\TenderMailService::sendResultMail($unusedPdo,1,1),
 fn()=>App\Services\TenderMailService::sendForApproval($unusedPdo,1),
 fn()=>App\Services\TenderMailService::sendFinalDocumentsToCustomer($unusedPdo,1),
 fn()=>App\Services\TenderReminderService::sendGeneralReminders($unusedPdo),
 fn()=>App\Services\TenderReminderService::sendDueReminders($unusedPdo),
 fn()=>(new App\Services\TenderPortalReminderService())->run($unusedPdo),
] as $legacyCall){try{$legacyCall();throw new RuntimeException('Legacy tender service reached database');}catch(DomainException){}}

routeCheck(App\Http\TenantTenderRouteBoundary::enforce('/system/tenders',true),'Reviewed tender blocked');
routeCheck(App\Http\TenantTenderRouteBoundary::enforce('/system/customers',false),'Unrelated route blocked');
$_ENV['TENANT_OFFER_READS']='0';
routeCheck(App\Http\TenantTenderRouteBoundary::enforce('/system/tenders/document-download',false),'Legacy mode changed');
App\Tenancy\LegacyOfferAccess::requireLegacy();
echo "Route metadata: reviewed paths, closed defaults, HEAD inheritance and direct legacy-service gates passed.\n";

routeCheck($routes['GET']['/system/tenders/approvals']['tenantReady']===true&&$routes['GET']['/system/tenders/approvals']['handler']===[App\Http\Controller\TenantTenderApprovalInboxController::class,'index'],'Approval inbox route not tenant ready');

routeCheck($routes['GET']['/system/tenders/approval-package']['tenantReady']===true&&$routes['GET']['/system/tenders/approval-package']['handler']===[App\Http\Controller\TenantTenderApprovalPackageController::class,'download'],'Approval package route not tenant ready');
routeCheck($routes['GET']['/system/tenders/archive-download']['tenantReady']===true&&$routes['GET']['/system/tenders/archive-download']['handler']===[App\Http\Controller\TenantTenderArchiveController::class,'download'],'Tender archive route not tenant ready');
foreach(['GET','POST'] as $method)routeCheck($routes[$method]['/system/tenders/delivery']['tenantReady']===true&&$routes[$method]['/system/tenders/delivery']['handler']===[App\Http\Controller\TenantTenderDeliveryController::class,'index'],'Tender delivery route not tenant ready');
foreach(['GET','POST'] as $method)routeCheck($routes[$method]['/system/tenders/public-links']['tenantReady']===true&&$routes[$method]['/system/tenders/public-links']['handler']===[App\Http\Controller\TenantTenderPublicLinkController::class,'index'],'Tender public-link administration route not tenant ready');
routeCheck($routes['GET']['/tender/package']['tenantReady']===true&&$routes['GET']['/tender/package']['access']===App\Http\Router::PUBLIC&&$routes['GET']['/tender/package']['handler']===[App\Http\Controller\TenantTenderPublicLinkController::class,'page'],'Tender public package page not tenant ready');
routeCheck($routes['POST']['/tender/package-access']['tenantReady']===true&&$routes['POST']['/tender/package-access']['access']===App\Http\Router::PUBLIC&&$routes['POST']['/tender/package-access']['handler']===[App\Http\Controller\TenantTenderPublicLinkController::class,'access'],'Tender public package exchange not tenant ready');
routeCheck($routes['GET']['/tender/package-download']['tenantReady']===true&&$routes['GET']['/tender/package-download']['access']===App\Http\Router::PUBLIC&&$routes['GET']['/tender/package-download']['handler']===[App\Http\Controller\TenantTenderPublicLinkController::class,'download'],'Tender public package download not tenant ready');
