<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressMatcher;
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
$_SESSION['_csrf']='fixture-csrf';
parse_str($argv[1]??'',$_GET);parse_str($argv[2]??'',$_POST);$_REQUEST=array_replace($_GET,$_POST);
$config=['recipients'=>[],'excluded_prefixes'=>['WENZEL ILV'],'name_threshold'=>82,'score_threshold'=>80,'cron_enabled'=>false];
$error='';$runs=[];$run=null;$latestRunId=0;$files=[['name'=>'beliebiger-name.csv']];
$customers=[['id'=>42,'name'=>'Müller Logistik GmbH','external_customer_id'=>null,'zip'=>'8010','city'=>'Graz','country_code'=>'AT']];
$records=[];
for($i=2;$i<=56;$i++) {
 $data=array_fill_keys(App\Services\ShippingnetAddressCsv::HEADERS,'');
 $data=array_replace($data,['ID'=>'A'.$i,'BusinessPartnerNumber'=>'SN'.$i,'AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Musterstraße 5','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'false','IsSubCarrier'=>'true']);
 $records[]=['line'=>$i,'raw'=>'<script>window.sourceExecuted=true</script>; Rohdaten','raw_base64'=>'','data'=>$data,'error'=>$i===5?'Zeile fehlerhaft':''];
}
$previous=json_decode((string)($_POST['previous_decisions']??'{}'),true)?:[];
$decisions=array_replace($previous,(array)($_POST['decision']??[]));
$plan=ShippingnetAddressMatcher::calculate($records,['customers'=>$customers,'addresses'=>[['id'=>5,'customer_id'=>42]],'mappings'=>[]],$config,$decisions)+['simulation'=>true,'filename'=>'beliebiger-name.csv','sha256'=>str_repeat('a',64)];
$page=max(1,min(2,(int)($_REQUEST['page']??1)));$pages=2;$visibleRows=array_slice($plan['rows'],($page-1)*50,50);
if (isset($_GET['queue'])) {
 $job=['id'=>str_repeat('b',32),'kind'=>'preview','status'=>$_GET['job_status']??'queued','filename'=>'beliebiger-name.csv','message'=>'Wartet auf Worker','error'=>''];
 if ($job['status']!=='completed') {$plan=null;$visibleRows=[];}
}
echo (new App\Views\ViewRenderer())->render('shippingnet-addresses/index',get_defined_vars());
