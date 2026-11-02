<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_pdf_bootstrap.php';
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fracht-/Mautmatrix – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
session_start();
$v=json_decode(file_get_contents(getenv('PALLET_TOLL_VIEW') ?: '/private/tmp/weconnect-pallet-toll-20261028/evidence/view.json'),true,512,JSON_THROW_ON_ERROR);
$offerId=1;$blockInstanceId=0;$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit langem Namen'];
$selectedSet=$v['set'];$selectedSetId=(int)$selectedSet['id'];$sets=[$selectedSet];$rows=$customerRows=$v['rows'];$zones=$v['zones'];$lines=$v['lines'];$selectedMatrixName='Fracht-/Mautmatrix';
$selectedCountry='AT';$recipientCountry='';$selectedZoneModel='';$selectedPallet='EUP';$freightEditStatus='open';$legendShort='EUP';
$freightBlockData=['freight_type'=>'piece_goods','freight_matrix_sender_country'=>'AT','freight_matrix_sender_zip'=>'8502','freight_matrix_sender_city'=>'Synthetischer Absenderort','freight_matrix_assistant_load_unit_code'=>'EUP'];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$basisPalletTypes=$freightPalletTypes=$palletTypes=[['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP']];$palletOptions=['EUP'=>'EUP'];
$zonePlzMap=$zoneModelOptions=$zoneModelsByCountry=$weightOptions=$prices=$offerLineByRowZone=[];
foreach($lines as $line){$key=$line['price_row_id'].'_'.$line['zone_id'];$offerLineByRowZone[$key]=$line;$prices[$key]=$line['net_price'];}
if(isset($_GET['preview'])) {
 $error='';$token='synthetic-only';
 $source=file_get_contents(dirname(__DIR__).'/fixtures/freight_matrix_pallet_toll.tsv');
 $post=['matrix_import_price_basis'=>'FP','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Absenderort','freight_load_unit_code'=>'EUP','excel_matrix_data'=>$source];
 $result=App\Services\FreightMatrixPalletToll::recognized($source,'FP');
 require dirname(__DIR__,2).'/app/Views/offers/freight-ai-preview.php';return;
}
if(isset($_GET['legacy'])) {$selectedSet['tariff_basis']='PAL';}
$path=dirname(__DIR__,2).'/app/Views/offers/freight.php';
if(isset($_GET['baseline']) && getenv('MATRIX_BASELINE_ROOT')){if(isset($_GET['preview'])) {
 $error='';$token='synthetic-only';
 $source=file_get_contents(dirname(__DIR__).'/fixtures/freight_matrix_pallet_toll.tsv');
 $post=['matrix_import_price_basis'=>'FP','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Absenderort','freight_load_unit_code'=>'EUP','excel_matrix_data'=>$source];
 $result=App\Services\FreightMatrixPalletToll::recognized($source,'FP');
 require dirname(__DIR__,2).'/app/Views/offers/freight-ai-preview.php';return;
}
if(isset($_GET['legacy'])) {$selectedSet['tariff_basis']='PAL';}
$path=getenv('MATRIX_BASELINE_ROOT').'/app/Views/offers/freight.php';}
require $path;
