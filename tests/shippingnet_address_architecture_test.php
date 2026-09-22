<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
$root=dirname(__DIR__);$routes=file_get_contents($root.'/app/Http/routes.php');
foreach(['app/Services/RevenueService.php','app/Services/ShippingnetCompanyImportService.php','public/cron/revenue-import/index.php'] as $removed) mailCheck(!file_exists($root.'/'.$removed),'Retired importer must not return: '.$removed);
foreach(['/cron/revenue-import','/system/revenue/import-now','/system/revenue/profile-save','/system/revenue/company-import-reprocess'] as $removed) mailCheck(!str_contains($routes,"'".$removed."'"),'Retired import route must not return');
foreach(['get','post'] as $method) mailCheck(str_contains($routes,"->".$method."('/system/settings/shippingnet-companies', [ShippingnetAddressController::class, 'index'], Router::SUPERADMIN)"),'Import settings and mutations require superadmin route access');
mailCheck(str_contains($routes,"->get('/system/settings/shippingnet-companies/search', [ShippingnetAddressController::class, 'search'], Router::SUPERADMIN)"),'Company lookup has explicit access');
mailCheck(str_contains($routes,"->get('/system/settings/shippingnet-companies/comparison', [ShippingnetAddressController::class, 'comparison'], Router::SUPERADMIN)"),'Address comparison requires explicit access');
foreach(glob($root.'/app/Services/ShippingnetAddress*.php') as $file) mailCheck(!preg_match('/Revenue(?:Service|ReportingService)|revenue_(?:facts|import)|Translogica/i',file_get_contents($file)),'Company services are independent of revenues');
$reporting=file_get_contents($root.'/app/Services/RevenueReportingService.php');
mailCheck(!preg_match('/\b(INSERT INTO|UPDATE revenue|DELETE FROM)\b/',$reporting),'Reporting service is read-only');
mailCheck(str_contains($routes,"->post('/system/settings/shippingnet-companies/adopt-field', [ShippingnetAddressController::class, 'adoptField'], Router::SUPERADMIN)"),'Field adoption is a protected POST route');
mailCheck(!str_contains($routes,"->get('/system/settings/shippingnet-companies/adopt-field'"),'No mutating GET endpoint');
foreach(['index','search','status','comparison','adoptField'] as $method) foreach(['anonymous'=>401,'denied'=>403] as $mode=>$status) {
    $process=proc_open([PHP_BINARY,__DIR__.'/support/shippingnet_address_access_worker.php',$method,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    mailSame(0,proc_close($process),'Access worker: '.$error);$response=json_decode($out,true,512,JSON_THROW_ON_ERROR);
    mailSame($status,$response['status'],'Denied access status');mailSame(0,$response['queries'],'Denied user cannot access customer/import data');
}
$process=proc_open([PHP_BINARY,__DIR__.'/support/shippingnet_address_access_worker.php','adoptField','csrf'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
mailSame(0,proc_close($process),'CSRF worker: '.$error);$response=json_decode($out,true,512,JSON_THROW_ON_ERROR);
mailSame(419,$response['status'],'Field adoption checks CSRF');mailSame(0,$response['queries'],'Rejected CSRF has no DB access');
echo "shippingnet address architecture tests passed\n";
