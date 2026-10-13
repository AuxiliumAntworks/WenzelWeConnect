<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/(assets|vendor)/~',$path)){$file=realpath($root.'/public'.$path);if(!$file||!str_starts_with($file,realpath($root.'/public').'/')){http_response_code(404);exit;}$mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}
require __DIR__.'/customer_original_preview_fixture.php';$p=originalPreviewDb();$db=trim(file_get_contents($root.'/original-preview-db.txt'));if(!preg_match('/^customer_originals_preview_[a-f0-9]{12}$/D',$db))throw new RuntimeException('Invalid test DB');$p->exec('USE '.$db);App\Core\Database::$db=$p;
session_name('originals_isolated_test');session_start();$_ENV['TENANT_TENDER_WORKFLOWS']='1';$_ENV['APP_ENV']='local';
foreach(['actor','tenant','revision','readonly','view_as','impersonation'] as $flag)if(isset($_GET['test_'.$flag]))$_SESSION['test_'.$flag]=(int)$_GET['test_'.$flag];
require $root.'/app/Helpers/helpers.php';
function csrf_check():void {if(!is_string($_POST['_csrf']??null)||!hash_equals(csrf_token(),$_POST['_csrf']))throw new DomainException('CSRF ungültig.');}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void {$GLOBALS['wenzel_page_header_aside_html']=App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']+$attributes);}
function page_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null):void {App\Admin\Layout::pageStart($title,$subtitle,App\Auth\Auth::user(),$kicker,$compact);}
function page_end():void {echo '</main>';App\Admin\Layout::htmlEnd();}
try {
 $actions=['/system/customers/tender-originals/upload'=>[App\Http\Controller\CustomerTenderOriginalController::class,'upload'],'/system/customers/tender-originals/years'=>[App\Http\Controller\CustomerTenderOriginalController::class,'years'],'/system/customers/tender-originals/download'=>[App\Http\Controller\CustomerTenderOriginalController::class,'download'],'/system/tenders/customer-originals'=>[App\Http\Controller\TenderCustomerOriginalController::class,'select']];
 if(isset($actions[$path])){[$class,$method]=$actions[$path];echo (new $class())->$method();exit;}
 if($path==='/system/customers/show'){
  page_back_action('/system/customers','Zur Übersicht');page_start('Synthetische Kundenakte','Originaldokumente für Ausschreibungen',false,'Unternehmen');
  echo '<nav class="wc-actions"><button class="wc-button" id="customer-tab-button-documents" role="tab" aria-selected="true">Dokumente</button></nav>';
  echo (new App\Http\Controller\CustomerTenderOriginalController())->panel((int)($_GET['id']??1));
  echo '<script>document.querySelectorAll("[data-customer-tab-panel=documents]").forEach(function(p){p.hidden=false;});</script>';page_end();exit;
 }
 if(in_array($path,['/system/tenders/show','/system/tenders/documents'],true)){
  $id=(int)($_GET['id']??1);$tenant=(int)($_SESSION['test_tenant']??1);$actor=App\Auth\Auth::user()['id'];$docs=new App\Tenancy\TenantTenderDocuments($p,$root);$row=$docs->authorize($actor,$tenant,$id);$canUpload=true;$documents=$docs->listing($actor,$tenant,$id);$guideStep=2;$selectedGroup='original';$versionSelection=null;$versionable=$removalForms=[];$groups=['original'=>'Originaldokumente'];$fields=$batchFields=[];$originalsAvailable=(bool)$documents;
  $customerOriginalsPanel=(new App\Http\Controller\TenderCustomerOriginalController())->panel($row,true);
  page_back_action('/system/tenders','Zur Übersicht');page_start('Synthetische Ausschreibung','Originaldokumente',false,'Unternehmen');
  require $root.'/app/Views/tenancy/tender-documents-guide.php';page_end();exit;
 }
 http_response_code(404);
}catch(Throwable $e){http_response_code($e instanceof DomainException?403:500);echo e($e->getMessage());}
