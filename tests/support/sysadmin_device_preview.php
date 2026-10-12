<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
$_ENV['TENANT_WORKSPACE_UI']='0';
session_name('SYSADMIN_DEVICE_SYNTHETIC');session_start();
require $root.'/app/bootstrap.php';
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-device-requests';
if(is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic server required');
$db=trim(file_get_contents($root.'/preview-db.txt'));if(!preg_match('/^weconnect_sysadmin_preview_[a-f0-9]{10}$/',$db))throw new RuntimeException('Invalid fixture');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec("SET time_zone='+00:00'");(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if($path==='/fixture/session'){
 $id=(int)($_GET['actor']??1);$_SESSION=['user_id'=>$id,'2fa_passed'=>true,'device_credential_id'=>10+$id];
 if(isset($_GET['view']))$_SESSION['superadmin_view_role_id']=2;
 header('Location: /system/settings/trusted-networks');exit;
}
if($path==='/fixture/state'){header('Content-Type: application/json');echo json_encode(['enabled'=>App\Services\SysadminDeviceAuthenticationPolicy::enabled($pdo),'audit_count'=>(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()]);return;}
$_SERVER['REMOTE_ADDR']='192.0.2.10';
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=App\Admin\SettingsNavigation::backButton($_SERVER['REQUEST_URI']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 if($start===false||$end===false)throw new RuntimeException('Shared header moved');eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
require $root.'/app/Helpers/admin.php';
if($path==='/system/settings/trusted-networks'){
 if(isset($_GET['before'])){
  require_login();$edit=null;$rows=$pdo->query('SELECT * FROM trusted_networks')->fetchAll();$testAccessCreated=null;$testAccessRows=[];$networkBasePath=$path;
  require $root.'/server-before/app/Views/system/trusted-networks.php';return;
 }
 (new App\Http\Controller\SystemAdministrationController())->trustedNetworks();return;
}
http_response_code(404);
