<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressMatcher;
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><script src="/vendor/uikit/uikit.min.js"></script><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
$_SESSION['_csrf']='fixture-csrf';
parse_str($argv[1]??'',$_GET);parse_str($argv[2]??'',$_POST);$_REQUEST=array_replace($_GET,$_POST);
$config=['recipients'=>[],'excluded_prefixes'=>['WENZEL ILV'],'name_threshold'=>82,'score_threshold'=>80,'cron_enabled'=>false,'sales_volume_only'=>true];
$error='';$jobs=[];$job=['id'=>str_repeat('b',32),'kind'=>'preview','status'=>'completed','filename'=>'beliebiger-name.csv','message'=>'Simulation abgeschlossen','error'=>''];$runs=[];$run=null;$latestRunId=0;$files=[['name'=>'beliebiger-name.csv']];
$customers=[['id'=>42,'name'=>'MÜLLER LOGISTIK GMBH','external_customer_id'=>null,'shippingnet_numbers'=>[0=>['SN2']],'zip'=>'8010','city'=>'Graz','country_code'=>'AT','street'=>'WeConnect Straße 1','main_customer_number'=>'K0042','uid_number'=>'ATU12345678']];
$customers[0]['latest_vat_check']=['uid_checked'=>'ATU12345678','checked_at'=>'2026-09-09 10:00:00','check_ok'=>1,'is_valid'=>1,'name_match_score'=>98,'address_match_score'=>72,'name_match_status'=>'ok','address_match_status'=>'warning','vies_name'=>'Müller Logistik GmbH','vies_address'=>"Amtliche Straße 1\n8010 Graz",'system_name'=>'Müller Logistik GmbH','system_address'=>'WeConnect Straße 1','message'=>'UID gültig'];
$records=[];
for($i=2;$i<=56;$i++) {
 $data=array_fill_keys(App\Services\ShippingnetAddressCsv::HEADERS,'');
 $data=array_replace($data,['ID'=>'A'.$i,'BusinessPartnerNumber'=>'SN'.$i,'AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Musterstraße 5','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'false','IsSubCarrier'=>'true']);
 $records[]=['line'=>$i,'raw'=>'<script>window.sourceExecuted=true</script>; Rohdaten','raw_base64'=>'','csv_data'=>$data,'data'=>$data,'error'=>$i===5?'Zeile fehlerhaft':''];
}
if (isset($_GET['identity'])) {
 $records[0]['data']['_uid']=$customers[0]['uid_number'];$records[0]['data']['AddressLine1']=$customers[0]['street'];
 unset($customers[0]['shippingnet_numbers']);
}
if (isset($_GET['field'])) unset($customers[0]['shippingnet_numbers']);
$previous=json_decode((string)($_POST['previous_decisions']??'{}'),true)?:[];
$decisions=App\Services\ShippingnetAddressQueue::decisions(array_replace($previous,(array)($_POST['decision']??[])));
$plan=ShippingnetAddressMatcher::calculate($records,['customers'=>$customers,'addresses'=>[['id'=>5,'customer_id'=>42]],'mappings'=>[]],$config,$decisions)+['simulation'=>true,'filename'=>'beliebiger-name.csv','sha256'=>str_repeat('a',64)];
$plan['counts']=array_count_values(array_column($plan['rows'],'status'));$plan['total_rows']=count($plan['rows']);
$plan['decisions']=$decisions;
$category=App\Services\ShippingnetAddressResultService::category((string)($_POST['category']??$_POST['current_category']??$_GET['category']??''));
$all=$plan['rows'];$indices=$category==='' ? array_keys($all) : (App\Services\ShippingnetAddressResultService::index($all)[$category]??[]);
$selection=App\Services\ShippingnetAddressResultService::page($indices,isset($_POST['category'])?1:(int)($_REQUEST['page']??1));
$plan=array_replace($plan,array_diff_key($selection,['indices'=>true]));$plan['category']=$category;
$page=$plan['page'];$pages=$plan['pages'];$visibleRows=[];
foreach($selection['indices'] as $index) {
 $row=$all[$index];$row['comparison_source']=App\Services\ShippingnetAddressComparisonService::source($row['data']);
 $address=$row['customer_address_id'] ? ['id'=>5,'label'=>'Niederlassung Graz','name'=>'Müller Lager','street'=>'Lagerstraße 5','zip'=>'8020','city'=>'Graz','country_code'=>'AT'] : null;
 $row['comparison_target']=App\Services\ShippingnetAddressComparisonService::target($customers[0],$address);
 $row['comparison_suggestion']=!$row['customer_id'];$visibleRows[]=$row;
}
$plan['rows']=array_map(static fn($i)=>$all[$i],$selection['indices']);
if (isset($_GET['queue'])) {
 $job=['id'=>str_repeat('b',32),'kind'=>'preview','status'=>$_GET['job_status']??'queued','filename'=>'beliebiger-name.csv','message'=>'Wartet auf Worker','error'=>''];
 if ($job['status']!=='completed') {$plan=null;$visibleRows=[];}
}
echo (new App\Views\ViewRenderer())->render('shippingnet-addresses/index',get_defined_vars());
