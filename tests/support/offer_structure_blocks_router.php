<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
require __DIR__.'/offer_structure_blocks_database.php';
session_save_path('/private/tmp/weconnect-structure-blocks-20261019/sessions');session_start();
$_SESSION['csrf']??=bin2hex(random_bytes(24));
function e(?string $s):string{return htmlspecialchars($s??'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function checked(bool $v):string{return $v?' checked':'';}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function csrf_field():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function alert_saved():void{if(isset($_GET['saved']))echo '<div class="uk-alert-success" role="status">Gespeichert</div>';}
function page_back_action(string $url,string $label):void{$GLOBALS['fixture_back']=[$url,$label];}
function page_start(string $title,string $subtitle):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">EINSTELLUNGEN</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside"><a class="uk-button uk-button-default wc-page-header__back" href="'.e($GLOBALS['fixture_back'][0]).'">'.e($GLOBALS['fixture_back'][1]).'</a></div></header>';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script></body></html>';}
$service=new App\Services\OfferStructureBlockSettings($pdo);$assignmentError='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}
 if(($_POST['action']??'')==='assign_structure_block'){
  [$id,$revision]=array_pad(explode(':',(string)($_POST['structure_block']??''),2),2,'');
  try{$service->assign(1,null,(int)$id,(string)($_POST['insert_area']??''),$revision);header('Location: /system/settings/offer-structure?saved=1');exit;}
  catch(DomainException $e){$assignmentError=$e->getMessage();http_response_code(422);}
 }else{http_response_code(400);exit('Only the synthetic assignment action is enabled');}
}
$rules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY sort_order,id')->fetchAll();
$parentOptions=array_values(array_filter($rules,fn($r)=>(int)$r['is_superblock']===1));
$structureBlocks=$service->rows($rules);$blockAssignmentReady=true;$canAssignBlocks=true;
if(($_GET['mode']??'')==='empty')$structureBlocks=[];
if(($_GET['mode']??'')==='readonly')$canAssignBlocks=false;
if(($_GET['mode']??'')==='migration')$blockAssignmentReady=false;
if(($_GET['mode']??'')==='error')$assignmentError='Der Baustein wurde inzwischen geändert. Bitte die Seite neu laden.';
echo(new App\Views\ViewRenderer())->render('settings/offer-structure',compact('rules','parentOptions','structureBlocks','blockAssignmentReady','canAssignBlocks','assignmentError'));
