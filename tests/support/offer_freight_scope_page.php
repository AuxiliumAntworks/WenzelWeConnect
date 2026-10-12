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

$mode=PHP_SAPI==='cli'?($argv[1]??'normal'):($_GET['mode']??'normal');
$blocksReady=$blockEditorReady=true;$blockTemplatesReady=false;
$offerBlocksLocked=$mode==='locked';$offerBlockLockWarningHtml='';$serviceGroupUi=[];
$o=['id'=>10];$availableBlocks=[];$blockInstances=[];
$scopes=['AT 8324 Kirchberg/Raab','DE 20095 Hamburg','', '   ', '<script>alert("x")</script> & Test', str_repeat('Sehr langer Geltungsbereich für mehrere Abholstellen und Destinationen · ',6)];
foreach($scopes as $i=>$scope){
 $blockInstances[]=['id'=>101+$i,'block_id'=>1,'block_code'=>'freight.table','library_code'=>'freight.table','library_name'=>'Frachtkosten-Tabelle','title'=>'Frachtkosten','display_number'=>(string)($i+1),'is_enabled'=>1,'edit_status'=>'complete','data_json'=>json_encode(['freight_matrix_basis_country_scope'=>$scope])];
}
$blockInstances[]=['id'=>107,'block_id'=>2,'block_code'=>'custom.text','library_code'=>'custom.text','library_name'=>'Anderer Baustein','title'=>'Bedingungen','display_number'=>'7','is_enabled'=>1,'edit_status'=>'complete','data_json'=>json_encode(['freight_matrix_basis_country_scope'=>'Darf nicht erscheinen'])];
foreach(['{invalid','null','[]','{"freight_matrix_basis_country_scope":[]}'] as $json){$b=$blockInstances[0];$b['id']=108+count($blockInstances);$b['data_json']=$json;$blockInstances[]=$b;}
$blockInstances[]=['id'=>200,'block_id'=>3,'block_code'=>'logistics.services','library_code'=>'logistics.services','library_name'=>'Logistik-Leistungen','title'=>'Logistik-Leistungen','display_number'=>'1','is_enabled'=>1,'edit_status'=>'complete','data_json'=>json_encode(['logistics_child_ids'=>[101,102],'logistics_child_ids_touched'=>true])];
$blockInstances[6]['service_group_id']=200;
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot TEST-2026','Isolierte Prüfung mit synthetischen Daten');
$view=dirname(__DIR__,2).'/app/Views/offers/show.php';
if($mode==='before')$view=dirname(__DIR__,3).'/baseline/app/Views/offers/show.php';
$source=file_get_contents($view);$start=strpos($source,'    if ($blocksReady) {');$end=strpos($source,'    // Fracht-/Tarifpositionen werden',$start);
if($start===false||$end===false)throw new RuntimeException('Angebotsbereich wurde verschoben.');
eval(substr($source,$start,$end-$start));page_end();
