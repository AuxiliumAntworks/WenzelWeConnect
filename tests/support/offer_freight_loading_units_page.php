<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_pdf_bootstrap.php';
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Matrixgrunddaten – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/country-select.js"></script></body></html>';}
session_start();
$state=$argv[1]??'loading';
$v=['set'=>['id'=>50,'tariff_basis'=>'PAL','country_code'=>'AT','name'=>'Gewichtsmatrix','pallet_type_code'=>'IBC','pallet_type_name'=>'IBC Container'],
'rows'=>[['id'=>701,'row_label'=>'bis 50 kg','pallet_count'=>1,'sort_order'=>10],['id'=>702,'row_label'=>'bis 100 kg','pallet_count'=>1,'sort_order'=>20]],
'zones'=>[['id'=>801,'zone_number'=>1,'zone_name'=>'Zone 1'],['id'=>802,'zone_number'=>2,'zone_name'=>'Zone 2']],
'lines'=>[['id'=>1,'price_row_id'=>701,'zone_id'=>801,'net_price'=>34.85],['id'=>2,'price_row_id'=>701,'zone_id'=>802,'net_price'=>40.07],['id'=>3,'price_row_id'=>702,'zone_id'=>801,'net_price'=>44.08],['id'=>4,'price_row_id'=>702,'zone_id'=>802,'net_price'=>52.98]]];
$bulkiness=['rows'=>$state==='empty'?[]:[['kg'=>'1750','unit'=>'ldm'],['kg'=>'333.5','unit'=>'cbm']],'revision'=>'synthetic','error'=>'','draft'=>[],'saved_lines'=>[]];
if($state==='error'){$bulkiness['error']='Sperrigkeit: Bitte einen positiven kg-Wert eingeben.';$bulkiness['rows'][0]['kg']='-1';$bulkiness['saved_lines']=['1.750 kg je ldm'];$bulkiness['draft']=['offer_line_price'=>['1'=>'88,99'],'matrix_basis_description'=>'Lange wiederhergestellte Beschreibung'];}
if($state==='error')$bulkiness['rows']=[1=>$bulkiness['rows'][0],7=>$bulkiness['rows'][1]];
$bulkiness=null;
for ($zone=3; $zone<=6; $zone++) {
    $v['zones'][]=['id'=>800+$zone,'zone_number'=>$zone,'zone_name'=>'Zone '.$zone];
    foreach ([701,702] as $row) $v['lines'][]=['id'=>count($v['lines'])+1,'price_row_id'=>$row,'zone_id'=>800+$zone,'net_price'=>50+$zone];
}
$offerId=1;$blockInstanceId=0;$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit langem Namen'];
$selectedSet=$v['set'];$selectedSetId=(int)$selectedSet['id'];$sets=[$selectedSet];$rows=$customerRows=$v['rows'];$zones=$v['zones'];$lines=$v['lines'];$selectedMatrixName='Gewichtsmatrix';
$selectedCountry='AT';$recipientCountry='';$selectedZoneModel='';$selectedPallet='PK';$freightEditStatus='open';$legendShort='IBC';
$freightBlockData=['freight_type'=>'piece_goods','freight_matrix_sender_country'=>'AT','freight_matrix_sender_zip'=>'8502','freight_matrix_sender_city'=>'Synthetischer Absenderort','freight_matrix_assistant_load_unit_code'=>'PK'];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$basisPalletTypes=$freightPalletTypes=$palletTypes=[['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];$palletOptions=['PK'=>'Paket'];
$zonePlzMap=$zoneModelOptions=$zoneModelsByCountry=$weightOptions=$prices=$offerLineByRowZone=[];
foreach($lines as $line){$key=$line['price_row_id'].'_'.$line['zone_id'];$offerLineByRowZone[$key]=$line;$prices[$key]=$line['net_price'];}
if ($state==='stored') { $freightBlockData=array_merge($freightBlockData,json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR)); }
$basisPalletTypes[]=['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP','length_cm'=>'120','width_cm'=>'80'];
$basisPalletTypes[]=['code'=>'LONG','name'=>str_repeat('Langer Lademittelname ',8),'short_label'=>'Lang','length_cm'=>'180','width_cm'=>'100'];
$basisPalletTypes[]=['code'=>'KG','name'=>'Gewicht in kg','short_label'=>'kg'];
$customerRows=$rows=[['id'=>701,'row_label'=>'1 EUHP','pallet_count'=>1,'sort_order'=>10],['id'=>702,'row_label'=>'ab 5 EUHP','pallet_count'=>5,'sort_order'=>20]];
$selectedSet['pallet_type_code']='EUR_80X60';$selectedSet['pallet_type_name']='Halbpalette';
$basisPalletTypes[]=['code'=>'EUR_80X60','name'=>'Halbpalette','short_label'=>'HP','length_cm'=>'80','width_cm'=>'60'];
$freightBlockData['freight_matrix_basis_pallet_type_code']='EUR_80X60';
$freightBlockData['freight_matrix_basis_pallet_length_cm']='80';$freightBlockData['freight_matrix_basis_pallet_width_cm']='60';
$freightBlockData['freight_matrix_basis_pallet_height_cm']='200';$freightBlockData['freight_matrix_basis_weight_to']='300';
if($state==='multiple') $freightBlockData[\App\Services\OfferFreightLoadingUnits::DATA]=[
 ['code'=>'EUR_80X60','name'=>'Halbpalette','short_label'=>'HP'],['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];
$path=(getenv('BASIS_VIEW_ROOT') ?: dirname(__DIR__,2)).'/app/Views/offers/freight.php';
if ($state === 'before') {
    $root = getenv('LOADING_UNITS_BASELINE_ROOT') ?: dirname(__DIR__,2).'/before';
    $path = $root.'/app/Views/offers/freight.php';
    if (!is_file($path)) throw new RuntimeException('Baseline view missing; set LOADING_UNITS_BASELINE_ROOT.');
}
require $path;
