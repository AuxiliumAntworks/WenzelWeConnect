<?php
declare(strict_types=1);
// Actual Auth, Router, controller, CSRF, views, tenant checks and writes; only session establishment and outer frame are synthetic.
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
ini_set('display_errors','0');
// Match the production 500 boundary without running notification/error-delivery integrations.
set_exception_handler(static function(Throwable $error):void{http_response_code(500);header('Cache-Control: no-store');echo 'Synthetic server error boundary';});
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')||str_starts_with($path,'/storage/fonts/'))return false;
require __DIR__.'/tenant_document_rights_database.php';
$pdo=documentRightsTestDatabase();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['TENANT_WORKSPACE_UI']='0';
$_ENV['TENANT_PERMISSION_UI']=is_file((string)getenv('WECONNECT_DOCUMENT_RIGHTS_TEST_SESSIONS').'/ui-off')?'0':'1';
$dir=(string)getenv('WECONNECT_DOCUMENT_RIGHTS_TEST_SESSIONS');
if(is_link($dir)||!is_dir($dir)||fileowner($dir)!==posix_geteuid()||realpath(dirname($dir))!=='/private/tmp'||!str_starts_with(basename($dir),'weconnect-doc-rights-'))throw new RuntimeException('Synthetic session directory required');
session_save_path($dir);session_name('DOC_RIGHTS_SYNTHETIC');session_start();
if($path==='/fixture/session'){
 $actor=(int)($_GET['actor']??1);if(!in_array($actor,[0,1,2,3,4,5],true)){http_response_code(400);exit;}
 $_SESSION=['user_id'=>$actor,'2fa_passed'=>($_GET['mfa']??'1')==='1','device_credential_id'=>10+$actor];
 if(isset($_GET['view']))$_SESSION['superadmin_view_role_id']=2;
 if(isset($_GET['impersonate'])){$_SESSION['superadmin_impersonation_origin_user_id']=3;$_SESSION['superadmin_impersonated_user_id']=$actor;$_SESSION['device_credential_id']=13;}
 header('Content-Type: application/json');echo json_encode(['csrf'=>csrf_token()]);return;
}
function require_login():void{App\Auth\Auth::requireLogin();}
function page_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
 foreach(['storage/fonts/montserrat/montserrat-local.css','vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system">';
 $kicker=App\Admin\PageHeaderContext::kicker($_SERVER['REQUEST_URI'],$kicker);
 $headerLogo=null;$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 require __DIR__.'/tenant_document_rights_header.php';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/global-toast.js"></script><script src="/assets/admin/dropdown.js"></script><script src="/assets/admin/responsive-admin.js"></script></body></html>';}
require $root.'/app/Helpers/admin.php';
if(isset($_GET['baseline']) && $_SERVER['REQUEST_METHOD']==='GET'){
 require __DIR__.'/document_rights_reference_views/TenantActionController.php';
 echo (new App\Http\Controller\TenantActionController(new App\Views\ViewRenderer(__DIR__.'/document_rights_reference_views')))->index();return;
}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Missing fixture route';}
