<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
require __DIR__.'/tenant_offer_customer_document_http_database.php';$pdo=documentHttpTestDatabase();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['APP_URL']='http://127.0.0.1:8088';
$dir=(string)getenv('WECONNECT_DOCUMENT_HTTP_SESSIONS');if(is_link($dir)||!is_dir($dir)||fileowner($dir)!==posix_geteuid()||realpath(dirname($dir))!=='/private/tmp'||!str_starts_with(basename($dir),'weconnect-document-http-'))throw new RuntimeException('Synthetic session directory required');
session_save_path($dir);session_name('DOCUMENT_HTTP_SYNTHETIC');session_start();
if($path==='/fixture/session'){
 $actor=(int)($_GET['actor']??1);if(!in_array($actor,[0,1,2,3],true)){http_response_code(400);exit;}
 $_SESSION=['user_id'=>$actor,'2fa_passed'=>($_GET['mfa']??'1')==='1','device_credential_id'=>10+$actor];
 if(isset($_GET['view']))$_SESSION['superadmin_view_role_id']=91;
 if(isset($_GET['impersonate'])){$_SESSION['superadmin_impersonation_origin_user_id']=3;$_SESSION['superadmin_impersonated_user_id']=$actor;$_SESSION['device_credential_id']=13;}
 $workspace=new App\Tenancy\TenantWorkspace($pdo);$state=$workspace->state($actor,$_SESSION);if($actor&&isset($_GET['tenant']))$workspace->select($actor,(int)$_GET['tenant'],$state['revision'],$_SESSION);
 header('Content-Type: application/json');echo json_encode(['csrf'=>csrf_token()]);return;
}
if($path==='/fixture/workspace'){$w=new App\Tenancy\TenantWorkspace($pdo);$state=$w->state((int)$_SESSION['user_id'],$_SESSION);$w->select((int)$_SESSION['user_id'],(int)$_GET['tenant'],$state['revision'],$_SESSION);echo 'switched';return;}
if($path==='/fixture/mode'){$_SESSION['fixture_mode']=$_GET;echo 'set';return;}
foreach($_SESSION['fixture_mode']??[] as $k=>$v)if(in_array($k,['APP_ENV','TENANT_OFFER_READS','TENANT_WORKSPACE_UI'],true))$_ENV[$k]=$v;
function csrf_check():void{App\Security\Csrf::verifyRequest();}
function current_user_id():int{return (int)(App\Auth\Auth::user()['id']??0);}
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css','assets/admin/company-picker.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';echo '<script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$hasHeaderLogo=false;$headerAsideHtml=isset($GLOBALS['back'])?App\Admin\Ui::button($GLOBALS['back'][1],$GLOBALS['back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']):'';$layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main>';foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/company-picker.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js','vendor/uikit/uikit.min.js','vendor/uikit/uikit-icons.min.js','assets/admin/global-toast.js'] as $a)echo '<script src="/'.$a.'"></script>';echo '</body></html>';}
// The ONLY mapping to the prepared controller is this guarded synthetic server.
if(($_GET['baseline']??'')==='1'){App\Auth\Auth::requireLogin();$c=App\Tenancy\TenantCustomerRelation::context($pdo,requireExplicitTenant:true);$data=(new App\Tenancy\TenantOfferCustomerDocumentPage($pdo))->data($c['actor'],$c['tenant'],(int)$_GET['offer_id'],(int)$_GET['id'],$c['workspace'],str_repeat('b',32));extract($data,EXTR_SKIP);require (getenv('DOCUMENT_HTTP_BASELINE')?:$root.'/tests/support/customer_document_completion_reference/documents/show.php.fixture');return;}
require_once $root.'/app/Helpers/admin.php';
if(in_array($_GET['baseline']??'', ['edit','index'],true)) {
 App\Auth\Auth::requireLogin();$context=App\Tenancy\TenantCustomerRelation::documentContext($pdo);$pages=new App\Tenancy\TenantCustomerDocumentPages($pdo);$name=$_GET['baseline'];
 $data=$name==='edit'?$pages->edit($context,(int)($_GET['id']??0),$_GET,str_repeat('b',32)):$pages->index($context,$_GET,str_repeat('b',32));extract($data,EXTR_SKIP);$source=file_get_contents($root.'/tests/support/customer_document_completion_reference/documents/'.$name.'.php.fixture');eval('?>'.str_replace('dirname(__DIR__, 3)',var_export($root,true),$source));return;
}
if($path==='/fixture/mail-assign') {
 App\Auth\Auth::requireLogin();$context=['pdo'=>$pdo,'user_id'=>(int)App\Auth\Auth::user()['id'],'selection'=>['connection_id'=>71,'mailbox_id'=>81,'folder_id'=>'synthetic-inbox']];
 $messageId='synthetic-message';$message=['subject'=>'Synthetische Nachricht mit langem Betreff für die Zuordnung','hasAttachments'=>true];$content='attachments';$target=($_GET['target']??'customer')==='lead'?'lead':'customer';$backUrl='/mail?message_id=synthetic-message';$selectedCustomer=['id'=>1,'name'=>'Wenzel Testunternehmen mit langem Namen'];$selectedTargetId=1;$selectedLead=['id'=>1,'name'=>'Synthetischer Lead'];$contactOptions=[];$contactAddresses=[];$matchLabel='Auswahl prüfen';
 $customerDocumentImportForm=$target==='customer'?(new App\Tenancy\TenantCustomerDocumentMailImport($pdo))->form($context,$messageId):null;
 $file=(isset($_GET['before'])?$root.'/tests/support/customer_document_completion_reference/mail/assign.php.fixture':$root.'/app/Views/mail/assign.php');$source=str_replace("dirname(__DIR__,3)",var_export($root,true),file_get_contents($file));eval('?>'.$source);return;
}
if($path==='/fixture/expire') {
 App\Auth\Auth::requireLogin();csrf_check();$secret=$_SESSION['tenant_permission_form_key'];$context=App\Tenancy\PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,(int)App\Auth\Auth::user()['id']);$context['expires']=time()-10;header('Content-Type: application/json');echo json_encode(array_replace($_POST,App\Tenancy\PermissionFormContext::sign($context,$secret)));return;
}
if (in_array($path,['/fixture/import-form','/fixture/import-context','/fixture/transition'],true)) {
 App\Auth\Auth::requireLogin();$mail=['pdo'=>$pdo,'user_id'=>(int)App\Auth\Auth::user()['id'],'selection'=>['connection_id'=>71,'mailbox_id'=>81,'folder_id'=>'synthetic-inbox']];$import=new App\Tenancy\TenantCustomerDocumentMailImport($pdo);header('Content-Type: application/json');
 if($path==='/fixture/transition') {$document=App\Services\CustomerDocumentService::document($pdo,21);if(isset($_GET['stale']))$document['title']='Earlier rendered title';$shownAttachments=App\Services\CustomerDocumentService::attachmentRows($pdo,21);if(isset($_GET['stale_attachment']))$shownAttachments[0]['original_name']='Earlier file name';echo json_encode(App\Tenancy\TenantCustomerDocumentTransitionForms::prepare($pdo,'edit',21,$document,array_column($shownAttachments,'id'),null,$shownAttachments));return;}
 if($path==='/fixture/import-form'){echo json_encode($import->form($mail,'synthetic-message'));return;}
 try {csrf_check();$context=$import->context($mail,$_GET['message']??'synthetic-message',1,$_POST,$_SESSION);echo json_encode($context);}catch(Throwable $error){http_response_code($error instanceof App\Tenancy\PermissionConflict?409:403);echo json_encode(['error'=>'rejected','synthetic_diagnostic'=>$error->getMessage()]);}return;
}
if ($path==='/fixture/panels') {
 App\Auth\Auth::requireLogin();$context=App\Tenancy\TenantCustomerRelation::documentContext($pdo);$secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$id=1;
 $kind=$_GET['kind']??'customer';$before=($_GET['before']??'')==='1';$panel=(new App\Tenancy\TenantCustomerDocumentPanels($pdo))->data($context,1,$kind==='offer'?1:null,$secret);
 if ($kind==='offer') {
  $offerId=1;$documentOffer=['id'=>1,'customer_id'=>1,'customer_name'=>'Wenzel Test','offer_number'=>'SYNTHETIC-1','title'=>'Synthetisches Angebot'];$offerDocuments=[];$relatedCustomerDocumentsReady=true;$relatedLeadDocumentsReady=true;$relatedDocuments=$panel['rows'];foreach($relatedDocuments as &$row)$row['_document_source']='customer_document';unset($row);
  $customerAddressMaps=[];$offerAddressMaps=[];$addressMapsReady=false;$canUploadOfferDocuments=$panel['upload'];$documentUploadForm=$panel['form'];$documentContext=$context;$tenantId=$context['tenant'];
  $file=($before?$root.'/tests/support/customer_document_completion_reference/offers/documents.php.fixture':$root.'/app/Views/offers/documents.php');$source=file_get_contents($file);$source=str_replace("__DIR__.'/address-maps.php'",var_export($root.'/app/Views/offers/address-maps.php',true),$source);eval('?>'.$source);return;
 }
 $offerContext=null;$customerDocumentCount=$panel['count'];$customerDocumentsReady=true;$customerDocuments=$panel['rows'];$customerAddressMaps=[];$customerDocumentTenantMode=true;$canCreateCustomerDocument=$panel['create'];$canUploadCustomerDocument=$panel['upload'];$customerDocumentUploadForm=$panel['form'];
 $file=($before?$root.'/tests/support/customer_document_completion_reference/customers/show.php.fixture':$root.'/app/Views/customers/show.php');$source=file_get_contents($file);$start=strpos($source,"if($"."offerContext!==null){require __DIR__.'/tenant-documents.php';}");if($start===false)$start=strpos($source,"if($"."offerContext!==null && empty($"."customerDocumentTenantMode))");$end=strpos($source,'echo $customerTenderOriginalsPanel',$start);if($start===false||$end===false)throw new RuntimeException('Customer panel fixture boundary changed');
 $source=substr($source,$start,$end-$start);$source=str_replace("__DIR__.'/address-maps.php'",var_export($root.'/app/Views/customers/address-maps.php',true),$source);
 page_back_action('/system/customers','Zur Übersicht');page_start('Wenzel Test','Kunde');eval('use App\\Admin\\Ui; use App\\Auth\\Auth; use App\\Services\\CustomerDocumentService;'.$source);page_end();return;
}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Not found';}
