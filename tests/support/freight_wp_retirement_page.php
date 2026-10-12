<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_matrix_bootstrap.php';
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Preisumrechnung – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
session_start();matrixStorageSeed();
App\Services\OfferFreightMatrixService::materialize($contactPdo,10,50,120,77);
$customerRows=[['id'=>701,'row_label'=>'2 EUP'],['id'=>702,'row_label'=>'ab 11 EUP'],['id'=>703,'row_label'=>'WP · FP']];
$zones=$contactPdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=50 ORDER BY id')->fetchAll();
$zonePlzMap=[801=>'8010–8055',802=>'74–75'];$offerId=10;$blockInstanceId=120;$selectedSetId=50;$offerLineByRowZone=[];
foreach($contactPdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120')->fetchAll() as $line){$offerLineByRowZone[$line['price_row_id'].'_'.$line['zone_id']]=$line;}
$root=dirname(__DIR__,2);$source=file_get_contents($root.(isset($_GET['before'])?'/baseline':'').'/app/Views/offers/freight.php');
$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen mit langem Namen'];
$start=strpos($source,'    page_back_action(');$end=strpos($source,' alert_saved();');eval(substr($source,$start,$end-$start));
echo '<section id="customer-matrix" class="uk-card uk-card-default w-card uk-margin-top">';
$start=strpos($source, '        echo \'<form id="customerMatrixForm"');$end=strpos($source,"        $".'legendLong =',$start);
$markup=substr($source,$start,$end-$start);$markup=str_replace("__DIR__.'/freight-row-label.php'",var_export($root.(isset($_GET['before'])?'/baseline':'').'/app/Views/offers/freight-row-label.php',true),$markup);eval($markup);
$start=strpos($source,'        echo \'<div id="customer-matrix-tools"');$end=strpos($source,"        echo '</section>';",$start);eval(substr($source,$start,$end-$start));
echo '</section></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/offer-freight-row-label.js"></script></body></html>';
