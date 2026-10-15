<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function current_user_id():int{return 1;}
function require_login():void{}
function csrf_field():string{return '<input type="hidden" name="csrf" value="synthetic-only">';}
function csrf_check():void{if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}}
function alert_saved():void{}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function checked(bool $v):string{return $v?' checked':'';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Isolierte Prüfung';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 if($start===false||$end===false)throw new RuntimeException('Gemeinsamer Kopf wurde verschoben.');
 eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}

// Synthetic-only POST/redirect fixture; production authorization is exercised separately.
if (PHP_SAPI !== 'cli') {
 session_start();
 if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  if (($_POST['offer_id'] ?? '') !== '10' || ($_POST['action'] ?? '') !== 'assign' || ($_POST['block_id'] ?? '') !== '600' || ($_POST['group_id'] ?? '') !== '200') { http_response_code(400); exit('Unexpected synthetic operation'); }
  $_SESSION['overview_dropped'] = true;
  header('Location: /?saved=1#offer-blocks', true, 303); exit;
 }
}
$mode=PHP_SAPI==='cli'?($argv[1]??'normal'):($_GET['mode']??'normal');
$blocksReady=$blockEditorReady=true;$blockTemplatesReady=false;
$offerBlocksLocked=$mode==='locked';$offerBlockLockWarningHtml='';$serviceGroupUi=[];
$canOfferAction=static fn(string $action):bool => $mode!=='readonly' || $action!=='edit';
$o=['id'=>10];$availableBlocks=[];$blockInstances=[];
$serviceGroupUi=$mode==='no-ui'?[]:['canEdit'=>!in_array($mode,['locked','readonly'],true),'revision'=>'synthetic','catalog'=>[],'groups'=>[],'deleted'=>[]];
$make=static function(int $id,string $code,string $title,int $parent=0,array $extra=[]):array{
 return $extra+['id'=>$id,'block_id'=>$id,'block_code'=>$code,'library_code'=>$code,'library_name'=>$title,'title'=>$title,'display_number'=>(string)$id,'is_enabled'=>1,'edit_status'=>'complete','data_json'=>'{}','document_sort_order'=>$id,'sort_order'=>$id,'structure_parent_id'=>$parent];
};
$blockInstances[]=$make(100,'logistics.services','Logistik-Leistungen');
for($i=1;$i<=12;$i++)$blockInstances[]=$make(100+$i,'custom.text.synthetic_'.$i,$i===12?'Sehr langer Bausteintitel für zusätzliche Transportleistungen und mehrere europäische Destinationen':'Leistung '.$i,100,['service_group_id'=>100]);
$blockInstances[]=$make(200,'logistics.services','Logistik-Leistungen Zweite Gruppe');
$blockInstances[]=$make(201,'warehouse.logistics','Lagerleistung',200);
$blockInstances[]=$make(300,'logistics.services','Teil- und Komplettladungen',0,['service_group_kind'=>'ltl_ftl','service_group_order'=>1]);
$blockInstances[]=$make(301,'freight.tl','Transport',300,['service_group_id'=>300]);
$blockInstances[]=$make(400,'wenzel.contact_group','Kontakt');
$blockInstances[]=$make(401,'wenzel.contact_persons_placeholder','Ansprechpartner',400);
$blockInstances[]=$make(500,'terms.conditions','Bedingungen am Angebotsende',0,['service_group_id'=>100,'service_group_terms'=>1]);
$blockInstances[]=$make(600,'custom.text','Freier Baustein',0,!empty($_SESSION['overview_dropped'])?['service_group_id'=>200]:[]);
$blockInstances=\App\Services\OfferBlockOrderingService::prepareInstances($blockInstances);
if($mode==='empty')$blockInstances=[];
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot TEST-2026','Isolierte Prüfung mit synthetischen Daten');
$view=dirname(__DIR__,2).'/app/Views/offers/show.php';
if($mode==='before')$view=dirname(__DIR__,3).'/baseline/app/Views/offers/show.php';
$source=file_get_contents($view);$start=strpos($source,'    if ($blocksReady) {');$end=strpos($source,'    // Fracht-/Tarifpositionen werden',$start);
if($start===false||$end===false)throw new RuntimeException('Angebotsbereich wurde verschoben.');
eval(substr($source,$start,$end-$start));echo '<a href="#moved-112">Sprungziel Testbaustein</a>';page_end();
