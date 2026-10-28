<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function user():array{return ['id'=>(int)($_SESSION['user_id']??1),'name'=>'Synthetischer Testbenutzer'];}
  public static function requireLogin():void{if(empty($_SESSION['user_id'])){http_response_code(401);exit;}}
  public static function can(string $p):bool{
   if(!in_array($p,['settings.view','settings.edit'],true))return $p==='offers.templates';
   try{(new \App\Services\Toll\TenantTollSettings(\App\Core\Database::pdo()))->permission(self::user()['id'],$p,self::viewAsRoleId());return true;}catch(\DomainException){return false;}
  }
  public static function requirePermission(string $p):void{if(!self::can($p)){http_response_code(403);exit('Forbidden');}}
  public static function isSysadmin(int $id=0):bool{return \App\Auth\SysadminAccess::allows(\App\Core\Database::pdo(),$id?:self::user()['id']);}
  public static function isSuperadmin(int $id=0):bool{return self::isSysadmin($id);}
  public static function viewAsRoleId():?int{return isset($_SESSION['view_role'])?(int)$_SESSION['view_role']:null;}
  public static function isViewAsActive():bool{return self::viewAsRoleId()!==null;}
  public static function isImpersonating():bool{return !empty($_SESSION['impersonating']);}
 }
}
namespace App\Core {final class Database {public static \PDO $connection;public static function pdo():\PDO{return self::$connection;}public static function optionalPdo():?\PDO{return null;}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_file($root.'/public'.$path))return false;
require __DIR__.'/toll_fixture.php';
$config=json_decode(file_get_contents($root.'/toll-test-fixture.json'),true);
\App\Core\Database::$connection=tollTestConnection($config['database']);
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(isset($_GET['actor']))$_SESSION['user_id']=(int)$_GET['actor'];else $_SESSION['user_id']??=1;
if(isset($_GET['view_role'])){if($_GET['view_role']==='0')unset($_SESSION['view_role']);else $_SESSION['view_role']=(int)$_GET['view_role'];}
if(isset($_GET['impersonating']))$_SESSION['impersonating']=$_GET['impersonating']==='1';
if(isset($_GET['_test_workspace']))$_SESSION['tenant_workspace']['revision']=(string)$_GET['_test_workspace'];
require $root.'/app/bootstrap.php';require $root.'/app/Helpers/admin.php';
if($path==='/system/settings/offers'){
 $settingsGroups=\App\Admin\SettingsNavigationCatalog::groups();require $root.'/app/Views/settings/offers.php';return;
}
if($path==='/system/settings/toll'){(require $root.'/app/Http/routes.php')->dispatch($_SERVER['REQUEST_METHOD'],$path);return;}
http_response_code(404);echo 'Not found';
}
