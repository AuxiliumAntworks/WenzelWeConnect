<?php
declare(strict_types=1);
// Synthetic HTTP fixture: renders the real view and validates submissions with the real service.
require dirname(__DIR__,2).'/vendor/autoload.php';
session_name('templateCompactPreview');session_start();
$_SESSION['csrf']??=bin2hex(random_bytes(24));
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function alert_saved():void{if(isset($_GET['saved']))echo '<p role="status">Synthetische Vorlage gespeichert und neu geladen.</p>';}
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$definitions=[
 ['Intermodale Zustellung','intermodal.delivery','Intermodal',['intermodal']],
 ['Destinationen','route.destinations','Straße, Intermodal, Schiff, Flug',[]],
 ['Frachtkosten-Tabelle','freight.table','Straße',['piece_goods','ltl_ftl']],
 ['Frachtkosten Tagespreis','freight.spot','Straße',['spot']],
 ['Frachtkosten LTL/FTL','freight.tl','Straße',['ltl_ftl']],
 ['Laufzeiten','surcharge.transit_time','Allgemein',[]],
 ['Zusatzleistungen','surcharge.additional_services','Allgemein',[]],
 ['Seefracht','sea.freight','Schiff',['sea']],
 ['Lagerlogistik','warehouse.logistics','Lager',['warehouse']],
 ['Mehrkosten','surcharge.additional_costs','Allgemein',[]],
 ['Übermaße','custom.text.uebermasse','Straße',[]],
 ['Mautzuschläge','surcharge.toll','Straße',[]],
 ['Treibstoffzuschläge','surcharge.fuel','Straße',[]],
 ['Tauschgebühren','surcharge.swap_fees','Straße',[]],
 ['Längenzuschläge','surcharge.length','Straße',[]],
 ['Gefahrgutzuschläge','surcharge.hazardous_goods','Allgemein',[]],
 ['SVS-Versicherung','surcharge.svs','Allgemein',[]],
 ['LVS-Versicherung','custom.text.lvs_versicherung','Lager',['warehouse']],
 ['Zoll','customs.services','Allgemein',[]],
 ['Lade- & Entladebedingungen','custom.text.lade_entladebedingungen','Allgemein',[]],
 ['Offert- und Übernahmebedingungen','terms.conditions','Allgemein',[]],
 ['Ergänzende Offert- und Übernahmebedingungen für Seefracht','custom.text.offert_und_uebernahmebedingungen_seefracht','Schiff',['sea']],
];
$blocks=$blockSectors=$templateNumberMap=[];
foreach($definitions as $i=>[$name,$code,$sector,$kinds]){
 $id=$i+1;$blocks[]=['id'=>$id,'name'=>$name,'code'=>$code,'sector_code'=>'general','group_name'=>$i>9?'Zuschläge':$name,'group_code'=>'general','service_group_kinds'=>json_encode($kinds),'service_group_terms'=>$code==='terms.conditions'?1:0];
 $blockSectors[$id]=['label'=>$sector,'codes'=>['general']];$templateNumberMap[$id]=['number'=>(string)(210+$i*10),'is_child'=>$i<18,'parent_label'=>$i<9?'Logistik-Bausteine':'Zuschläge & Mehrkosten'];
}
$selected=[5,6,10,12,13,14,16,21];
$serviceGroups=[['kind'=>'ltl_ftl','title'=>'LTL/FTL','block_ids'=>$selected]];
$form=['id'=>4,'name'=>'Standard LTL/FTL','code'=>'standard_tl','description'=>'','sort_order'=>400,'is_active'=>1];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}
 try{
  $plan=\App\Services\OfferServiceTemplateService::fromPost(new PDO('sqlite::memory:'),$_POST,$blocks);
  $_SESSION['compact_saved']=['plan'=>$plan,'selected'=>array_map('intval',$_POST['block_ids']??[]),'form'=>array_intersect_key($_POST,$form)+$form];
  header('Location: /system/settings/block-templates?edit=4&saved=1');exit;
 }catch(Throwable $e){http_response_code(422);echo e($e->getMessage());exit;}
}
if(isset($_SESSION['compact_saved'])&&!isset($_GET['fresh'])){
 $saved=$_SESSION['compact_saved'];$serviceGroups=$saved['plan'];$selected=$saved['selected'];$form=$saved['form'];
}
if(isset($_GET['long'])){$serviceGroups[0]['title']='LTL/FTL europaweite Direktverkehre mit sehr langer Leistungsgruppenbezeichnung';$serviceGroups[]=['kind'=>'warehouse','title'=>'Lagerlogistik für mehrere Standorte mit Zusatzleistungen','block_ids'=>[9,18,21]];$selected=array_values(array_unique(array_merge($selected,[9,18])));}
$edit=$form;$templates=[['id'=>4,'name'=>'Standard LTL/FTL','code'=>'standard_tl','item_count'=>count($selected)],['id'=>3,'name'=>'Standard Lagerlogistik','code'=>'standard_lagerlogistik','item_count'=>3]];
$mandatoryCodes=[];$serviceGroupsReady=!isset($_GET['legacy']);
if(isset($_GET['empty']))$blocks=[];
require dirname(__DIR__,2).'/app/Views/settings/block-templates.php';

if (isset($_GET["assignment_test"])) echo '<script src="/assignment-test.js" defer></script>';
