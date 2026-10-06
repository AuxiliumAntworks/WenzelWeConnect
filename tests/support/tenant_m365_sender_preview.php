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
$tenant=1;$error=isset($_GET['error'])?'Postfachfreigabe wurde inzwischen geändert. Bitte neu laden.':'';
$contexts=[['id'=>1,'name'=>'Wenzel Logistics GmbH','can_write'=>isset($_GET['readonly'])?0:1],['id'=>2,'name'=>'Global Mind','can_write'=>1]];
$panel=['contexts'=>$contexts,'target'=>$contexts[0],'rows'=>[]];
if(!isset($_GET['empty']))foreach([
 ['Operative Bearbeiterin','eva.beispiel@example.invalid','Persönliches Microsoft-Konto','eva.beispiel@example.invalid',true,false,0],
 ['Administrator mit sehr langem Namen für die gemeinsame Mobilprüfung','maximilian.musterverwaltung@example.invalid','Team Vertrieb international mit besonders ausführlicher Postfachbezeichnung','vertrieb.international@example.invalid',true,true,1],
 ['Inaktiver Benutzer','alter.benutzer@example.invalid','Altes Postfach','historisch@example.invalid',false,false,1],
 ['Geänderte Identität','account@example.invalid','Neues Postfach','neu@example.invalid',true,false,1],
] as $i=>$values){[$user_name,$connection_email,$display_name,$mailbox_address,$eligible,$effective,$is_allowed]=$values;$panel['rows'][]=compact('user_name','connection_email','display_name','mailbox_address','eligible','effective','is_allowed')+['id'=>$i+1,'fields'=>['context'=>'synthetic','signature'=>'synthetic']];}
if(isset($_GET['mail'])){
 $panel=['values'=>App\Services\TenantMailConfiguration::DEFAULTS,'own'=>[],'base'=>[],'credentials'=>true];$fields=[];
 $settingsSnapshot=App\Services\SettingsSnapshot::fromValues($panel['values']);
 $mailHealth=['problems'=>[],'transport'=>'php_mail','smtpHost'=>'','smtpPort'=>'587','smtpEnc'=>'tls'];
 $systemMailPreview=$signaturePreview='Synthetische Vorschau';$systemMailRedirectUri='https://example.invalid/callback';$reminderDiagnostics=$recentTests=[];$testReplyTo='';
 if(isset($_GET['before']))require $root.'/evidence/mail.php';
 else echo (new App\Views\ViewRenderer())->render('settings/mail',get_defined_vars());
}else echo (new App\Views\ViewRenderer())->render('settings/mail-senders',compact('tenant','panel','error'));
}
