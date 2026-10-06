<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static function user():array{return ['id'=>1,'name'=>'Synthetischer Administrator'];}
 public static function can(string $permission):bool{return false;}
 public static function isSuperadmin(int $id=0):bool{return false;}
 public static function isSysadmin(int $id=0):bool{return false;}
 public static function isViewAsActive():bool{return false;}
 public static function isImpersonating():bool{return false;}
}}
namespace App\Core {final class Database {
 public static function optionalPdo():?\PDO{return null;}
 public static function pdo():\PDO{
  static $pdo=null;if($pdo)return $pdo;
  $pdo=new \PDO('sqlite::memory:',null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
  $pdo->exec("CREATE TABLE users(id INTEGER,status TEXT); CREATE TABLE roles(id INTEGER,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER); CREATE TABLE app_tenants(id INTEGER); CREATE TABLE tenant_m365_sender_grants(tenant_id INTEGER); INSERT INTO users VALUES(1,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(1,1); INSERT INTO app_tenants VALUES(1)");
  return $pdo;
 }
}}
namespace App\Help {final class HelpService {public static function canView(?array $user=null):bool{return false;}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(404);exit;}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/(assets|vendor)/~',$path)){
 $file=realpath($root.'/public'.$path);$pub=realpath($root.'/public');
 if(!$file||!str_starts_with($file,$pub.'/')||!is_file($file)){http_response_code(404);exit;}
 $mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
}
spl_autoload_register(static function(string $c)use($root):void{if(str_starts_with($c,'App\\')){ $file=$root.'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($file))require_once $file;}});
require $root.'/app/Helpers/helpers.php';require $root.'/app/Helpers/admin.php';
$_ENV['APP_ENV']='local';$_SESSION=[];
$tenant=(int)($_GET['tenant']??2);$error=isset($_GET['error'])?'Die Versandarten wurden inzwischen geändert. Bitte neu laden.':'';
$contexts=[['id'=>1,'name'=>'Wenzel Logistics GmbH'],['id'=>2,'name'=>'Global Mind'],['id'=>3,'name'=>'Unternehmen mit besonders langem Namen zur Prüfung der mobilen Darstellung']];
$target=$contexts[$tenant-1]+['revision'=>1,'types'=>$tenant===1?array_keys(App\Tenancy\TenantNewsletterPolicy::TYPES):['presentation']];
$panel=compact('contexts','target');$fields=[];
echo (new App\Views\ViewRenderer())->render('settings/newsletter-types',compact('tenant','panel','fields','error'));
}
