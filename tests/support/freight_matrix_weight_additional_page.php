<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_pdf_bootstrap.php';
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gewichtsmatrix – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
session_start();
$parsed=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/../fixtures/freight_matrix_weight'.(isset($_GET['baseline'])?'':'_additional').'.tsv'),'GW');
$offerId=1;$blockInstanceId=0;$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit langem Namen'];
$selectedSet=['id'=>1,'name'=>'Gewichtsmatrix','tariff_basis'=>'PAL','country_code'=>'DE','currency'=>'EUR','pallet_type_code'=>'IBC','pallet_type_name'=>'IBC','max_weight_to_kg'=>2000];$selectedSetId=1;$sets=[$selectedSet];$selectedMatrixName='Gewichtsmatrix';
$rows=$zones=$lines=[];
foreach($parsed['zone_numbers'] as $zone)$zones[]=['id'=>$zone,'zone_number'=>$zone,'zone_name'=>'Zone '.$zone,'sort_order'=>$zone*10];
foreach($parsed['rows'] as $i=>$row){
 $rows[]=['id'=>$i+1,'pallet_count'=>1,'row_label'=>$row['label'],'weight_from_kg'=>$row['weight_from_kg'],'weight_to_kg'=>$row['weight_to_kg'],'sort_order'=>($i+1)*10];
 foreach($row['prices'] as $zone=>$price)$lines[]=['id'=>$i*5+$zone,'price_row_id'=>$i+1,'zone_id'=>$zone,'net_price'=>$price,'from_text'=>$row['label'],'pallet_count'=>1];
}
$customerRows=$rows;
$selectedCountry='DE';$recipientCountry='';$selectedZoneModel='';$selectedPallet='IBC';$freightEditStatus='open';$legendShort='IBC';
$freightBlockData=['freight_type'=>'piece_goods','freight_matrix_sender_country'=>'AT','freight_matrix_sender_zip'=>'8502','freight_matrix_sender_city'=>'Synthetischer Absenderort','freight_matrix_assistant_load_unit_code'=>'IBC'];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$basisPalletTypes=$freightPalletTypes=$palletTypes=[['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];$palletOptions=['IBC'=>'IBC'];
$zonePlzMap=$zoneModelOptions=$zoneModelsByCountry=$weightOptions=$prices=$offerLineByRowZone=[];
foreach($lines as $line){$key=$line['price_row_id'].'_'.$line['zone_id'];$offerLineByRowZone[$key]=$line;$prices[$key]=$line['net_price'];}
require dirname(__DIR__,2).'/app/Views/offers/freight.php';
