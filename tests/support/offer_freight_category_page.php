<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: synthetische Frachtkostenseite mit Lademittel-Kategorien (Ableitung von offer_freight_basis_page.php).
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
$state=$argv[1]??'filled';
$v=['set'=>['id'=>50,'tariff_basis'=>'PAL','country_code'=>'AT','name'=>'Gewichtsmatrix','pallet_type_code'=>'IBC','pallet_type_name'=>'IBC Container'],
'rows'=>[['id'=>701,'row_label'=>'bis 50 kg','pallet_count'=>1,'sort_order'=>10],['id'=>702,'row_label'=>'bis 100 kg','pallet_count'=>1,'sort_order'=>20]],
'zones'=>[['id'=>801,'zone_number'=>1,'zone_name'=>'Zone 1'],['id'=>802,'zone_number'=>2,'zone_name'=>'Zone 2']],
'lines'=>[['id'=>1,'price_row_id'=>701,'zone_id'=>801,'net_price'=>34.85],['id'=>2,'price_row_id'=>701,'zone_id'=>802,'net_price'=>40.07],['id'=>3,'price_row_id'=>702,'zone_id'=>801,'net_price'=>44.08],['id'=>4,'price_row_id'=>702,'zone_id'=>802,'net_price'=>52.98]]];
$bulkiness=['rows'=>$state==='empty'?[]:[['kg'=>'1750','unit'=>'ldm'],['kg'=>'333.5','unit'=>'cbm']],'revision'=>'synthetic','error'=>'','draft'=>[],'saved_lines'=>[]];
if($state==='error'){$bulkiness['error']='Sperrigkeit: Bitte einen positiven kg-Wert eingeben.';$bulkiness['rows'][0]['kg']='-1';$bulkiness['saved_lines']=['1.750 kg je ldm'];$bulkiness['draft']=['offer_line_price'=>['1'=>'88,99'],'matrix_basis_description'=>'Lange wiederhergestellte Beschreibung'];}
if($state==='error')$bulkiness['rows']=[1=>$bulkiness['rows'][0],7=>$bulkiness['rows'][1]];
$bulkiness=null;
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
$cat=fn($c)=>json_encode($c);
$freightPalletTypes=[['code'=>'IM_30','name'=>'30" Ladeeinheit','short_label'=>'IM_30','category_codes_json'=>$cat(['rail_intermodal'])],['code'=>'CONT','name'=>'Container','short_label'=>'CONT','category_codes_json'=>$cat(['general_cargo'])],['code'=>'EUR_120X80','name'=>'Europalette','short_label'=>'EUP','category_codes_json'=>$cat(['general_cargo','ftl_ltl'])],['code'=>'LDM','name'=>'Lademeter','short_label'=>'LDM','category_codes_json'=>$cat(['ftl_ltl'])]];
$basisPalletTypes=[['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC','category_codes_json'=>$cat(['general_cargo','ftl_ltl'])],['code'=>'IM_40','name'=>'40" Ladeeinheit','short_label'=>'IM_40','category_codes_json'=>$cat(['rail_intermodal'])],['code'=>'IM_20','name'=>'20" Ladeeinheit','short_label'=>'IM_20','category_codes_json'=>$cat(['rail_intermodal'])],['code'=>'CONT','name'=>'Container','short_label'=>'CONT','category_codes_json'=>$cat(['general_cargo'])],['code'=>'LDM','name'=>'Lademeter','short_label'=>'LDM','category_codes_json'=>$cat(['ftl_ltl'])]];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland','IT'=>'Italien'];
if(getenv('BASIS_VIEW_ROOT')){unset($basisPalletTypes);$basisPalletTypes=[['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];}
$path=(getenv('BASIS_VIEW_ROOT') ?: dirname(__DIR__,2)).'/app/Views/offers/freight.php';
if($state==='before'){if ($state==='stored') { $freightBlockData=array_merge($freightBlockData,json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR)); }
$basisPalletTypes[]=['code'=>'KG','name'=>'Gewicht in kg','short_label'=>'kg'];
$path=(getenv('BULKINESS_BASELINE_ROOT') ?: dirname(__DIR__,2).'/baseline').'/app/Views/offers/freight.php';}
require $path;
