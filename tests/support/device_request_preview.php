<?php
declare(strict_types=1);
// Loopback-only synthetic harness; no production environment or credentials.
if (PHP_SAPI!=='cli-server' || !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)) {http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) {return false;}
session_name('DEVICE_REQUEST_LOCAL');session_start();
require $root.'/app/bootstrap.php';
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-device-requests';
if(is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Isolated DB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname=weconnect_device_request_browser;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if($path==='/fixture/session'){
 $_SESSION=[];$actor=(int)($_GET['actor']??2);
 if($actor>0)$_SESSION=['user_id'=>$actor,'2fa_passed'=>true];
 $_SESSION['fixture_network']=($_GET['network']??'inside')==='outside'?'outside':'inside';
 header('Location: /system/login/');exit;
}
$_SERVER['REMOTE_ADDR']=($_SESSION['fixture_network']??'inside')==='inside'?'192.0.2.10':'198.51.100.5';
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Benutzer';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml=$GLOBALS['wenzel_page_header_aside_html']??'';
 unset($GLOBALS['wenzel_page_header_aside_html']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 if($start===false||$end===false)throw new RuntimeException('Shared header moved');
 eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
require $root.'/app/Helpers/admin.php';
if($path==='/system/login/' || $path==='/system/login' || $path==='/system/login/password/'){
 function direct_admin_html_start(string $title):void{App\Admin\Layout::htmlStart($title);}
 function direct_admin_html_end():void{App\Admin\Layout::htmlEnd();}
 function direct_auth_brand():void{App\Admin\Layout::authBrand();}
 function direct_offer_setting_value(string $key,string $default=''):string{return $key==='auth_m365_enabled'?'1':$default;}
 function direct_csrf_field():string{return csrf_field();}
 $error=$errorReference='';$source=file_get_contents($root.'/public/admin/login/'.(str_contains($path,'password')?'password/':'').'index.php');
 $source=substr($source,strpos($source,"direct_admin_html_start('Admin Login');"));
 if(isset($_GET['before'])){$start=strpos($source,'if (\\App\\Services\\DeviceRegistrationRequestService::available');$end=strpos($source,"echo '</div></main>';",$start);$source=substr($source,0,$start).substr($source,$end);}
 eval('use App\\Core\\Database;'.$source);return;
}
if($path==='/asset/login-logo'||$path==='/asset/login-background'){
 $file=dirname(__DIR__,2).'/preview/'.basename($path);if(is_file($file)){header('Content-Type: '.($path==='/asset/login-logo'?'image/svg+xml':'image/jpeg'));readfile($file);}else{http_response_code(404);}return;
}
if($path==='/system/users'){
 App\Auth\Auth::requireLogin();$q=$statusFilter='';$roleFilter=0;$statusOptions=['active'];$statusLabels=['active'=>'Aktiv'];$roleOptions=[];
 $stats=['total'=>0,'active'=>0,'inactive'=>0,'deleted'=>0,'without_contact'=>0,'device_authentication_disabled'=>0,'without_role'=>0];$users=[];$statusBadge=fn($s)=>e($s);
 require $root.'/app/Views/system/users.php';return;
}
$router=new App\Http\Router();
$router->get('/system/login/device-request',[App\Http\Controller\DeviceRegistrationRequestController::class,'start'],App\Http\Router::PUBLIC);
$router->get('/system/login/microsoft/start',[App\Http\Controller\AuthenticationController::class,'microsoftStart'],App\Http\Router::PUBLIC);
foreach(['GET','POST'] as $method){
 $router->add($method,'/system/device-requests/new',[App\Http\Controller\DeviceRegistrationRequestController::class,'create'],App\Http\Router::LOGIN);
 $router->add($method,'/system/users/device-requests',[App\Http\Controller\DeviceRegistrationRequestController::class,'index'],App\Http\Router::LOGIN);
}
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);}
