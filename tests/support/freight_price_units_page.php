<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_pdf_bootstrap.php';
foreach (['label','description'] as $column) $contactPdo->prepare('ALTER TABLE global_text_variables ADD '.$column.' TEXT')->execute();
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Frachttexte – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '<link rel="stylesheet" href="/assets/admin/editor-variables.css"><script src="/assets/admin/editor-variables.js"></script></head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';$hasHeaderLogo=false;
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script></body></html>';}
session_start();
$state=$_GET['state']??'filled';
$v=['set'=>['id'=>50,'tariff_basis'=>'PAL','country_code'=>'AT','name'=>'Gewichtsmatrix','pallet_type_code'=>'IBC','pallet_type_name'=>'IBC Container'],
'rows'=>[['id'=>701,'row_label'=>'bis 50 kg','pallet_count'=>1,'sort_order'=>10],['id'=>702,'row_label'=>'bis 100 kg','pallet_count'=>1,'sort_order'=>20]],
'zones'=>[['id'=>801,'zone_number'=>1,'zone_name'=>'Zone 1'],['id'=>802,'zone_number'=>2,'zone_name'=>'Zone 2']],
'lines'=>[['id'=>1,'price_row_id'=>701,'zone_id'=>801,'net_price'=>34.85],['id'=>2,'price_row_id'=>701,'zone_id'=>802,'net_price'=>40.07],['id'=>3,'price_row_id'=>702,'zone_id'=>801,'net_price'=>44.08],['id'=>4,'price_row_id'=>702,'zone_id'=>802,'net_price'=>52.98]]];
$bulkiness=['rows'=>$state==='empty'?[]:[['kg'=>'1750','unit'=>'ldm'],['kg'=>'333.5','unit'=>'cbm']],'revision'=>'synthetic','error'=>'','draft'=>[],'saved_lines'=>[]];
if($state==='error'){$bulkiness['error']='Sperrigkeit: Bitte einen positiven kg-Wert eingeben.';$bulkiness['rows'][0]['kg']='-1';$bulkiness['saved_lines']=['1.750 kg je ldm'];$bulkiness['draft']=['offer_line_price'=>['1'=>'88,99'],'matrix_basis_description'=>'Lange wiederhergestellte Beschreibung'];}
if($state==='error')$bulkiness['rows']=[1=>$bulkiness['rows'][0],7=>$bulkiness['rows'][1]];
if($state==='before')$bulkiness=null;
$offerId=1;$blockInstanceId=0;$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit langem Namen'];
$selectedSet=$v['set'];$selectedSetId=(int)$selectedSet['id'];$sets=[$selectedSet];$rows=$customerRows=$v['rows'];$zones=$v['zones'];$lines=$v['lines'];$selectedMatrixName='Gewichtsmatrix';
$selectedCountry='AT';$recipientCountry='';$selectedZoneModel='';$selectedPallet='PK';$freightEditStatus='open';$legendShort='IBC';
$freightBlockData=['freight_type'=>'piece_goods','freight_matrix_sender_country'=>'AT','freight_matrix_sender_zip'=>'8502','freight_matrix_sender_city'=>'Synthetischer Absenderort','freight_matrix_assistant_load_unit_code'=>'PK'];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$basisPalletTypes=$freightPalletTypes=$palletTypes=[['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];$palletOptions=['PK'=>'Paket'];
$zonePlzMap=$zoneModelOptions=$zoneModelsByCountry=$weightOptions=$prices=$offerLineByRowZone=[];
foreach($lines as $line){$key=$line['price_row_id'].'_'.$line['zone_id'];$offerLineByRowZone[$key]=$line;$prices[$key]=$line['net_price'];}
if(isset($_GET['legacy'])) {$selectedSet['tariff_basis']='PAL';}
$path=dirname(__DIR__,2).'/app/Views/offers/freight.php';
if(in_array($state,['before','before-filled'],true)){if(isset($_GET['legacy'])) {$selectedSet['tariff_basis']='PAL';}
$path=(getenv('BULKINESS_BASELINE_ROOT') ?: dirname(__DIR__,2).'/baseline').'/app/Views/offers/freight.php';}
$blockInstanceId=120;
$values=['content'=>$state==='empty'?'':json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Bisherige <b>Einleitung</b> {{offer_number}}']]]]),'post_content'=>$state==='empty'?'':'Bisherige Ausleitung mit langen Bedingungen und erhaltenen Angebotsdaten.','title'=>'Frachtkosten für ein Unternehmen mit einem sehr langen Namen','text_align'=>'justify','page_break_mode'=>'after'];
$freightTexts=['values'=>$values,'saved'=>$values,'revision'=>'synthetic','error'=>'','draft'=>[]];
if($state==='error'){$freightTexts['error']='Die Bausteintexte wurden inzwischen geändert. Bitte gespeicherten Stand vergleichen.';$freightTexts['saved']['content']='Parallel gespeicherte Einleitung';$freightTexts['values']['content']='Meine erhaltene Einleitung';$freightTexts['draft']=['offer_line_price'=>['1'=>'88,99'],'matrix_basis_description'=>'Erhaltene Beschreibung','offer_row_until'=>['701'=>'1']];}
if($state==='no-matrix')$lines=$zones=$customerRows=[];
$catalog=\App\Services\FreightPriceUnitCatalog::defaults();
if($state==='long')$catalog['shipment']['label']='je Sendung mit einer ausführlichen kundenspezifischen Bezeichnung für die gesamte Transportleistung';
if($state!=='empty')$freightBlockData[\App\Services\OfferFreightPriceUnit::DATA]=['code'=>'shipment','label'=>$state==='saved'?'Historische deaktivierte Einheit':$catalog['shipment']['label']];
$freightPriceUnit=\App\Services\OfferFreightPriceUnit::form($offerId,$blockInstanceId,$freightBlockData,$catalog);
if(isset($priceUnitSettingsPreview)) {
    $values=$catalog;$revision=\App\Services\FreightPriceUnitCatalog::revision($values);$error='';$newLabel='';
    if($_SERVER['REQUEST_METHOD']==='POST') { $values=$_POST['units']??[];$newLabel=$_POST['new_label']??'';
        try{\App\Services\FreightPriceUnitCatalog::validate($values);}catch(\DomainException $e){$error=$e->getMessage();http_response_code(422);}
    }
    require dirname(__DIR__,2).'/app/Views/settings/freight-price-units.php';
} else require $path;
