<?php
declare(strict_types=1);
if (PHP_SAPI==='cli') { parse_str($argv[1]??'', $_GET); }
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') { header('Content-Type: application/json'); unset($_POST['_csrf']); echo json_encode($_POST); exit; }
require __DIR__.'/offer_freight_matrix_bootstrap.php';
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fracht-Speicherleiste – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function alert_saved():void{}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/country-select.js"></script></body></html>';}
session_start();matrixStorageSeed();
App\Services\OfferFreightMatrixService::materialize($contactPdo,10,50,120,104);
$offerId=10;$blockInstanceId=120;$selectedSetId=50;
$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit sehr langem Namen & Logistik Gesellschaft'];
$selectedSet=$contactPdo->query('SELECT * FROM freight_tariff_sets WHERE id=50')->fetch();$sets=[$selectedSet];
$lines=$contactPdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120')->fetchAll();
$zones=$contactPdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=50 ORDER BY id')->fetchAll();
$customerRows=$contactPdo->query('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=50 ORDER BY sort_order')->fetchAll();
$rows=$customerRows;$prices=[];$zonePlzMap=[801=>'8010–8055',802=>'74–75'];$offerLineByRowZone=[];
foreach($lines as $line)$offerLineByRowZone[$line['price_row_id'].'_'.$line['zone_id']]=$line;
$freightBlockData=App\Services\OfferBlockInstanceService::data($contactPdo,120);
$freightBlockData+=['freight_type'=>'piece_goods','freight_matrix_basis_country_scope'=>str_repeat('Langer Geltungsbereich ',6)];
$recipientCountry='';$selectedCountry='AT';$selectedZoneModel='';$selectedPallet='';
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$zoneModelsByCountry=[];$zoneModels=[];$palletOptions=[];$freightPalletTypes=[['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP']];$basisPalletTypes=$freightPalletTypes;
$selectedMatrixName='';$weightOptions=[];$zoneModelOptions=[];$palletTypeOptions=[];
$legendShort='EUP';$freightNextUrl='/system/offers/block-edit/?offer_id=10&id=220';$freightEditStatus=$_GET['status']??'open';
$offerPdfOpenAllowed=isset($_GET['pdf']);
if(isset($_GET['empty'])){$lines=[];$zones=[];$customerRows=[];}
$root=dirname(__DIR__,2);$view=$root.(isset($_GET['before'])?'/baseline':'').'/app/Views/offers/freight.php';
require $view;
