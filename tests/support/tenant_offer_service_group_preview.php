<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$p=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require $p;}});
require dirname(__DIR__,2).'/app/Helpers/helpers.php';
$_SESSION=['_csrf'=>'synthetic'];
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Isolierte Gruppenprüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$_GET=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
$offerId=9;$offer=['offer_number'=>'SYNTHETIC-2026-0009'];$revision=str_repeat('a',64);$action=$_GET['action']??'create';$error=isset($_GET['error'])?'Das Angebot wurde inzwischen geändert. Bitte neu laden; Ihre Änderung wurde nicht ausgeführt.':'';
$long=isset($_GET['long']);
$base=['offer_id'=>9,'is_enabled'=>1,'block_code'=>'logistics.services','block_id'=>101,'service_group_order'=>10,'service_group_id'=>null,'service_group_terms'=>0,'sort_order'=>10];
$groups=[['id'=>20,'title'=>$long?'Lagerlogistik für internationale Kunden mit sehr langer Leistungsbezeichnung':'Lagerlogistik','service_group_kind'=>'warehouse']+$base,['id'=>21,'title'=>'Lagerlogistik Süd','service_group_kind'=>'warehouse','service_group_order'=>20]+$base];
$legacyGroups=[['id'=>22,'title'=>'Bestehende Logistikgruppe','service_group_kind'=>null,'display_number'=>'3']+$base];
$block=['id'=>30,'title'=>'Lagerleistungen & Handling','block_id'=>102,'block_code'=>'warehouse.logistics','service_group_id'=>20,'service_group_kind'=>null]+$base;
$rows=[...$groups,...$legacyGroups,$block,['id'=>31,'title'=>'Weiterer Lagerbaustein','block_id'=>102,'block_code'=>'warehouse.logistics','service_group_id'=>21,'service_group_kind'=>null]+$base];
$catalog=[102=>['id'=>102,'code'=>'warehouse.logistics','service_group_kinds'=>'["warehouse"]','service_group_terms'=>0]];
$affected=[$groups[0],$block];$id=20;$blockId=30;
if(isset($_GET['moved_target']))$rows[count($rows)-1]['service_group_id']=20;
if(isset($_GET['empty']))$legacyGroups=$groups=$rows=$affected=[];
if(!isset($_GET['baseline'])&&!isset($_GET['legacy'])){
 $serviceGroupReturnUrl='/system/offers/show?tenant=1&id=9#offer-blocks';
 $serviceGroupContext=App\Tenancy\TenantOfferServiceGroupFormContext::sign(1,1,9,'workspace',$revision,str_repeat('k',64));
}
if(isset($_GET['recovery']))$serviceGroupInput=['kind'=>'sea','title'=>'Individuelle Seefracht & <lange Bezeichnung>','existing_group_id'=>'22','group_id'=>'21','before_id'=>$action==='assign'?'31':'21'];
$root=isset($_GET['baseline'])?getenv('GROUP_FORM_BASELINE_ROOT'):dirname(__DIR__,2);
if(!$root)throw new RuntimeException('Baseline path required');
require $root.'/app/Views/offers/service-groups/'.(isset($_GET['error_page'])?'error':'action').'.php';
