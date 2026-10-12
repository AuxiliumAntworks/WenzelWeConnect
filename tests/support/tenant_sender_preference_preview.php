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
$senderOptions=[
 ['id'=>1,'mailbox_address'=>'system@globalmind.test','display_name'=>'Global Mind','mailbox_type'=>'shared','connection_email'=>'person@wenzel.test'],
 ['id'=>2,'mailbox_address'=>'person@wenzel.test','display_name'=>'Persönliche Wenzel-Adresse mit ausführlicher Bezeichnung','mailbox_type'=>'personal','connection_email'=>'person@wenzel.test'],
 ['id'=>3,'mailbox_address'=>'system@wenzel.test','display_name'=>'Wenzel System','mailbox_type'=>'shared','connection_email'=>'person@wenzel.test'],
];
if(isset($_GET['system']))unset($senderOptions[1]);
if(isset($_GET['empty']))$senderOptions=[];
$senderSelected=isset($_GET['before'])?($senderOptions[0]??null):App\Services\TenantSenderPreference::choose($senderOptions,['last_sender_mailbox_id'=>1],['system'=>'system@wenzel.test','domains'=>['wenzel.test']]);
$id=1;$mailMode='link';$offer=['offer_number'=>'TEST-001','customer_name'=>'Synthetisches Unternehmen'];
$transportLabel='Microsoft Graph (synthetische Vorschau)';$toDefault='customer@example.test';$ccDefault='';$archiveBcc='';$replyToDefault='person@wenzel.test';$subjectDefault='Synthetischer Angebotslink';$bodyDefault='Synthetische Vorschau ohne Versand';$userCopyEnabled=true;$userCopyPrefix='Kundenmail: ';$logs=[];
echo (new App\Views\ViewRenderer())->render('offers/send-mail',get_defined_vars());
}
