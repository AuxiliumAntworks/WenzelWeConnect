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
$tenant=1;$workspace='synthetic';$error=isset($_GET['error'])?'Die Mobilnummer des Kontakts muss eine eindeutige Landesvorwahl enthalten.':'';
$fields=['context'=>'synthetic','signature'=>'synthetic'];
$rights=['name'=>'Wenzel Logistics GmbH','send'=>!isset($_GET['readonly']),'others'=>false];
$settings=App\Services\SmsAdministration::DEFAULTS+['has_token'=>true];$settings['enabled']=1;
$settings['sender']='WeConnect';$body=isset($_GET['filled'])?'Guten Tag Frau Muster, Ihre Lieferung trifft morgen zwischen 08:00 und 10:00 Uhr ein.':'';
$company=isset($_GET['filled'])?['id'=>10,'name'=>'Internationales Musterunternehmen für Transport und Logistik GmbH']:null;
$selected=$company?['id'=>11,'name'=>'Anna-Maria Musterfrau mit einem besonders langen Namen','mobile'=>'+43 664 0000001','company'=>$company['name'],'customer_id'=>10,'email'=>'anna@example.invalid','subline'=>'+43 664 0000001 · anna@example.invalid','fields'=>$fields]:null;
$rows=[];$more=false;
if(!isset($_GET['empty']))foreach(['accepted','queued','simulated','rejected','uncertain'] as $i=>$status)$rows[]=['id'=>$i+1,'recipient_name'=>'Anna-Maria Musterfrau mit einem besonders langen Namen','recipient_mobile'=>'+43 664 0000001','body'=>str_repeat('Nachricht mit längerem Inhalt. ',5),'created_at'=>'2026-10-06 15:30:00','actor_name'=>'Maximilian Musterbenutzer','sender'=>'WeConnect','status'=>$status,'test_mode'=>$status==='simulated'?1:0,'provider_code'=>$status==='rejected'?4026:2000,'transfer_id'=>'synthetic-transfer-id'];
if($path==='/system/tools/sms/search'){
 header('Content-Type: application/json');
 $items=($_GET['kind']??'')==='company'?[['id'=>10,'name'=>'Musterunternehmen GmbH','subline'=>'Graz · 8010']]:[['id'=>11,'customer_id'=>10,'name'=>'Anna Musterfrau','mobile'=>'+43 664 0000001','subline'=>'+43 664 0000001 · anna@example.invalid','fields'=>$fields]];
 echo json_encode(['items'=>$items]);exit;
}
if(isset($_GET['settings'])){
 $values=$settings;$contexts=[['id'=>1,'name'=>'Wenzel Logistics GmbH'],['id'=>2,'name'=>'Global Mind']];
 echo (new App\Views\ViewRenderer())->render('sms/settings',compact('tenant','values','contexts','fields','error'));
}elseif(isset($_GET['permissions'])){
 $smsPermissionRows=[['id'=>1,'name'=>'Wenzel Logistics GmbH','membership'=>'active','can_send'=>1,'view_others'=>0,'fields'=>$fields],['id'=>2,'name'=>'Global Mind','membership'=>'disabled','can_send'=>0,'view_others'=>1,'fields'=>$fields]];
 $id=8;$u=['first_name'=>'Jörg','last_name'=>'Müller','name'=>'Jörg Müller','email'=>'user@example.invalid','username'=>'jmuster','status'=>'active'];
 $formErrors=$loadWarnings=$roles=$userRoles=$devices=$userColumns=[];$hasActiveDevice=$targetIsDeleted=$hasContactLink=false;$sysadminCount=1;
 $notificationPreferencesData=['id'=>$id,'definitions'=>[],'values'=>[],'error'=>'','saved'=>false];
 $salesAssignmentUserData=['id'=>$id,'canConfigure'=>false,'allowed'=>false,'recipient'=>false,'error'=>'','saved'=>false];
 if(isset($_GET['before']))$smsPermissionRows=[];
 echo (new App\Views\ViewRenderer())->render('users/edit',get_defined_vars());
}else echo (new App\Views\ViewRenderer())->render('sms/index',compact('tenant','workspace','rights','settings','fields','rows','more','error','body','selected','company'));
}
