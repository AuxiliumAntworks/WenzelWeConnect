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
if(isset($_GET['zone_model'])){
 // Nutzerauftrag 09.11.2026: sysadmin zone model overview from a real (SQLite) query through the service.
 $zp=new PDO('sqlite::memory:');$zp->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $zp->exec('CREATE TABLE freight_zone_models (id INTEGER PRIMARY KEY,country_code TEXT,name TEXT,sender_location_label TEXT,is_active INTEGER,sort_order INTEGER)');
 $zp->exec('CREATE TABLE freight_zone_model_zones (id INTEGER PRIMARY KEY,zone_model_id INTEGER,zone_number INTEGER,zone_name TEXT,sort_order INTEGER)');
 $zp->exec('CREATE TABLE freight_zone_model_plz_ranges (id INTEGER PRIMARY KEY,zone_id INTEGER,plz_from TEXT,plz_to TEXT,label TEXT,sort_order INTEGER)');
 $zp->exec("INSERT INTO freight_zone_models VALUES (23,'AT','AT_AT_8402_WERNDORF_10_6 Zonen mit sehr langem synthetischem Namen','8402 Werndorf',1,100),(24,'AT','Leeres Modell','',0,100)");
 $zp->exec("INSERT INTO freight_zone_model_zones VALUES (2,23,2,'Zone 2',20),(1,23,1,'Zone 1',10),(3,23,3,'Zone 3 ohne PLZ',30)");
 $zp->exec("INSERT INTO freight_zone_model_plz_ranges VALUES (1,1,'8000','8999','',10),(2,2,'7000','7999','PLZ 70-79',20),(3,2,'2000','2999','',10),(4,2,'2000','2999','',30)");
 $zoneMode=(string)$_GET['zone_model'];
 $zoneModelId=['full'=>23,'nolink'=>23,'empty'=>24,'none'=>0][$zoneMode];
 $freightZoneModel=\App\Services\OfferFreightZoneModelOverview::load($zp,$zoneModelId,$zoneMode!=='nolink');
}
if(isset($_GET['zone_sync'])){
 // Comparison with the matrix PLZ (synthetic offer 658 / set 51 / model 23) through the real service.
 require_once __DIR__.'/offer_freight_zone_sync_fixture.php';
 $sp=offer_freight_zone_sync_fixture();$sync=(string)$_GET['zone_sync'];
 if($sync==='locked')$sp->exec("UPDATE offers SET status='sent' WHERE id=658");
 if($sync==='same')$sp->exec("UPDATE freight_tariff_zone_plz_ranges SET plz_from='8010',plz_to='8055',label='PLZ 8010-8055' WHERE zone_id=322");
 $freightZoneModel=\App\Services\OfferFreightZoneModelOverview::load($sp,23,true);
 $freightZoneSync=\App\Services\OfferFreightZonePlzSync::preview($sp,658,9021,51,23)+['allowed'=>$sync!=='tenant','tariff_set_id'=>51,'error'=>$sync==='failed'?'Matrix-PLZ oder Zonenmodell wurden inzwischen geändert.':''];
}
require $path;
