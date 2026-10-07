<?php
declare(strict_types=1);
namespace App\Auth { final class Auth {
 public static int $actor=1;public static bool $view=false;
 public static function requireLogin():void{}
 public static function user():array{return ['id'=>self::$actor];}
 public static function isViewAsActive():bool{return self::$view;}
 public static function isImpersonating():bool{return false;}
}}
namespace App\Core {final class Database {public static \PDO $test;public static function pdo():\PDO{return self::$test;}public static function optionalPdo():?\PDO{return self::$test;}}}
namespace App\Http\Controller {
 final class SmsRedirect extends \RuntimeException{}
 abstract class AbstractController {
 protected function render(string $view,array $data=[]):string{return json_encode($data,JSON_THROW_ON_ERROR);}
 protected function redirect(string $url,int $status=302):never{throw new SmsRedirect($url,$status);}
 }
}
namespace {
function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function csrf_check():void{if(($_POST['_csrf']??'')!=='synthetic')throw new DomainException('CSRF');}
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Services\{SmsAccess,SmsAdministration,SmsContacts,SmsSecret,SmsService,LinkMobilitySmsClient};
use App\Tenancy\{PermissionConflict,PermissionFormContext};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function fails(callable $fn,string $type=DomainException::class):void{try{$fn();}catch(Throwable $e){check($e instanceof $type,'Wrong error: '.get_class($e).' '.$e->getMessage());return;}throw new RuntimeException('Expected '.$type);}
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-contactgroups_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-[a-z0-9_]+$~D',$runtime)===1,'Unsafe runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker missing');
$audited=!in_array('--plain',$argv,true);
$pdoClass=$audited?App\Core\AuditedPDO::class:PDO::class;
$pdo=new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database');
$db='weconnect_sms_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
$pdo->exec('USE `'.$db.'`');App\Core\Database::$test=$pdo;
$pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190));
 INSERT INTO users VALUES(1,'active','Sysadmin'),(2,'active','Sender'),(3,'active','Other Sender'),(4,'locked','Locked Sysadmin'),(5,'active','Superadmin'),(6,'active','User Manager');
 CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(100));
 INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'),(3,'staff','Staff'),(4,'manager','Manager');
 CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id));
 INSERT INTO user_roles VALUES(1,1),(2,3),(3,3),(4,1),(5,2),(6,4);
 CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100));
 INSERT INTO permissions VALUES(1,'customers.view'),(2,'users.manage'),(3,'settings.manage');
 CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id));
 INSERT INTO role_permissions VALUES(3,1),(4,1),(4,2),(4,3);");
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-foundation.sql')) as $s)$pdo->exec($s);
$pdo->exec("UPDATE app_tenants SET access_enabled=1;
 INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,1,'active'),(2,2,'active'),(3,1,'active'),(5,1,'active'),(6,1,'active');
 CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT);INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,1);
 CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190),main_customer_number VARCHAR(50),city VARCHAR(100),zip VARCHAR(50),street VARCHAR(100),country_code VARCHAR(2),address_quality_status VARCHAR(50),address_quality_reason VARCHAR(50),address_quality_source VARCHAR(50),uid_number VARCHAR(50),email VARCHAR(100));
 INSERT INTO customers(id,name) VALUES(10,'Synthetic Company'),(20,'Second Company');
 CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,status VARCHAR(20),default_processor_contact_id INT,default_sales_contact_id INT,PRIMARY KEY(tenant_id,customer_id));
 CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,first_name VARCHAR(100),last_name VARCHAR(100),mobile VARCHAR(80),phone VARCHAR(80),email VARCHAR(100),position VARCHAR(100),status VARCHAR(20));
 INSERT INTO customer_contacts VALUES(11,10,'Anna','Test','+43 664 0000001','','anna@example.invalid','Office','active'),(12,20,'Bob','Test','+49 170 0000001','','bob@example.invalid','Office','active'),(13,10,'Local','Number','0664 0000001','','local@example.invalid','Office','active'),(14,10,'Archived','Contact','+43 664 0000002','','old@example.invalid','Office','archived');");
check(!SmsAccess::ready($pdo),'Schema unexpectedly exists');
$schema=file_get_contents(dirname(__DIR__).'/_database/migrations/385_tenant_sms.sql');
foreach(App\Database\MigrationRunner::splitStatements($schema) as $s)$pdo->exec($s);
check(SmsAccess::ready($pdo),'Schema not ready');
if($audited){App\Core\Audit::ensureChangeLogStorage($pdo);$pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=9000000');}
$_ENV['TENANT_SMS_KEY']=str_repeat('s',32);
$a=new SmsAccess($pdo);$admin=new SmsAdministration($pdo);$contacts=new SmsContacts($pdo);
check($a->rights(1,2)['send']&&$a->rights(1,2)['others'],'Sysadmin needs membership');
check(!$a->rights(2,1)['send'],'Default grant');fails(fn()=>$a->rights(4,1));check(!$a->rights(5,1)['send'],'Superadmin bypass');
fails(fn()=>$admin->saveUser(2,1,3,0,true,true));fails(fn()=>$admin->saveUser(6,2,2,0,true,true));
$admin->saveUser(6,1,2,0,true,false);$admin->saveUser(1,1,3,0,true,false);$admin->saveUser(1,2,2,0,true,false);
check($a->rights(2,1)['send']&&!$a->rights(2,1)['others'],'Separate rights');
fails(fn()=>$admin->saveUser(1,1,2,0,true,true),PermissionConflict::class);
$settings=['enabled'=>'1','test_mode'=>'1','endpoint'=>'https://api.linkmobility.eu','sender'=>'WeConnect','sender_type'=>'alphanumeric','max_segments'=>'3','token'=>'SYNTHETIC-TOKEN'];
fails(fn()=>$admin->saveSettings(2,1,0,$settings));
$admin->saveSettings(6,1,0,$settings);$admin->saveSettings(1,2,0,$settings);
check(!isset($admin->publicSettings(1,1)['token_cipher']),'Secret exposed');
$cipher=$admin->settings(1)['token_cipher'];check(!str_contains($cipher,'SYNTHETIC'),'Plain credential');fails(fn()=>SmsSecret::decrypt(2,$cipher),RuntimeException::class);
fails(fn()=>$admin->saveSettings(1,1,0,$settings),PermissionConflict::class);
check(count($contacts->search(2,1,10,'Anna'))===1,'Contact search');
$admin->saveUser(1,1,5,0,true,false);check(count($contacts->search(5,1,10,'Anna'))===1,'Existing Superadmin customer read lost');
check(count($contacts->search(2,1,10,'example.invalid'))===2,'Contact metadata search');
check($contacts->search(2,1,10,'',12)===[],'Wrong company contact');
fails(fn()=>SmsContacts::mobile('0664 12345'),InvalidArgumentException::class);
check(SmsContacts::mobile('0043 664 1234567')==='+43 664 1234567','International prefix');
$r=$contacts->search(2,1,10,'',11)[0];$contact=['customer'=>10,'id'=>11,'identity'=>$r['identity']];
$calls=0;$wire=[];
$service=new SmsService($pdo,function($settings,$token,$mobile,$body,$request)use(&$calls,&$wire){$calls++;$wire=func_get_args();return ['status'=>'simulated','provider_code'=>2000,'transfer_id'=>'synthetic-transfer'];});
$form=['request'=>bin2hex(random_bytes(16)),'revision'=>1];
$id=$service->send(2,1,$form,$contact,'Test message');check($calls===1&&$wire[2]==='+43 664 0000001','Transport recipient mismatch');
check((int)$pdo->query("SELECT id FROM tenant_sms_messages WHERE request_id='".$form['request']."'")->fetchColumn()===$id,'Returned SMS ID replaced by audit ID');
check($pdo->query('SELECT status FROM tenant_sms_messages WHERE id='.$id)->fetchColumn()==='simulated','Provider result was not saved to SMS');
check($service->send(2,1,$form,$contact,'Changed replay')===$id&&$calls===1,'Duplicate sends');
$second=$service->send(3,1,['request'=>bin2hex(random_bytes(16)),'revision'=>1],$contact,'Other sender');
$service->send(2,2,['request'=>bin2hex(random_bytes(16)),'revision'=>1],$contact,'Other tenant');
check(count($service->history(2,1))===1,'Own history leak');check(count($service->history(1,1))===2,'Sysadmin history');
$admin->saveUser(1,1,2,1,true,true);check(count($service->history(2,1))===2,'Other history unavailable');
check(count($service->history(2,2))===1,'History tenant leak');
$admin->saveUser(1,1,2,2,false,false);check(count($service->history(2,1))===1,'Revoked read retained');fails(fn()=>$service->send(2,1,['request'=>bin2hex(random_bytes(16)),'revision'=>1],$contact,'Denied'));
$admin->saveUser(1,1,2,3,true,false);
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");check($service->history(2,1)===[],'Locked history');fails(fn()=>$a->requireSend(2,1));$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=1");check($service->history(2,1)===[],'Disabled membership history');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=1");
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');fails(fn()=>$a->requireSend(1,1));check($service->history(1,1)===[],'Revoked sysadmin history');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$pdo->exec("UPDATE customer_contacts SET mobile='+43 664 9999999' WHERE id=11");fails(fn()=>$service->send(2,1,['request'=>bin2hex(random_bytes(16)),'revision'=>1],$contact,'Stale contact'));$pdo->exec("UPDATE customer_contacts SET mobile='+43 664 0000001' WHERE id=11");
$beforeCalls=$calls;fails(fn()=>$service->send(2,1,['request'=>bin2hex(random_bytes(16)),'revision'=>0],$contact,'Stale config'),PermissionConflict::class);check($calls===$beforeCalls,'Stale config transmitted');
$pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,status) VALUES(1,10,'blocked')");fails(fn()=>$contacts->requireContact(2,1,10,11,$r['identity']));$pdo->exec('DELETE FROM customer_tenant_relations');
$unknownCalls=0;$unknown=new SmsService($pdo,function()use(&$unknownCalls){$unknownCalls++;throw new RuntimeException('SYNTHETIC transport failure');});$uncertain=['request'=>bin2hex(random_bytes(16)),'revision'=>1];
$unknownId=$unknown->send(2,1,$uncertain,$contact,'Uncertain');check($unknown->send(2,1,$uncertain,$contact,'Uncertain')===$unknownId&&$unknownCalls===1,'Uncertain retried');
check($service->history(2,1)[0]['status']==='uncertain','Timeout falsely rejected');
$pdo->exec("CREATE TRIGGER deny_sms_audit BEFORE INSERT ON tenant_sms_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
fails(fn()=>$service->send(2,1,['request'=>bin2hex(random_bytes(16)),'revision'=>1],$contact,'Audit failure'),PDOException::class);check($calls===$beforeCalls,'Audit failure sent');
$pdo->exec('DROP TRIGGER deny_sms_audit');
$count=$pdo->query('SELECT COUNT(*) FROM tenant_sms_messages')->fetchColumn();foreach(App\Database\MigrationRunner::splitStatements($schema) as $s)$pdo->exec($s);check($count==$pdo->query('SELECT COUNT(*) FROM tenant_sms_messages')->fetchColumn(),'Schema rerun deleted history');
foreach([[200,'{"statusCode":2000,"transferId":"abc"}',false,'accepted'],[200,'{"statusCode":2001,"transferId":"abc"}',false,'queued'],[200,'{"statusCode":2000,"transferId":"abc"}',true,'simulated'],[200,'{"statusCode":4002}',false,'rejected'],[200,'{"statusCode":5000}',false,'uncertain'],[500,'{}',false,'uncertain'],[200,'not-json',false,'uncertain'],[200,'{"statusCode":2000}',false,'uncertain']] as [$http,$json,$test,$status])check(LinkMobilitySmsClient::result($http,$json,$test)['status']===$status,'Provider interpretation');
// Real controller: signed tenant/workspace/recipient, search and CSRF boundaries.
$_SESSION=[];$_SERVER['REQUEST_METHOD']='GET';$_GET=[];$_POST=[];
$ws=new App\Tenancy\TenantWorkspace($pdo);$state=$ws->state(1,$_SESSION);$ws->select(1,1,$state['revision'],$_SESSION);
$controller=new App\Http\Controller\SmsController();$page=json_decode($controller->index(),true,512,JSON_THROW_ON_ERROR);
$_GET=['q'=>'Anna','customer'=>'10','tenant'=>'1'];$response=json_decode($controller->search(),true,512,JSON_THROW_ON_ERROR);$recipient=$response['items'][0]['fields'];
$_SERVER['REQUEST_METHOD']='POST';$_GET=['tenant'=>'1'];$_POST=$page['fields']+['recipient_context'=>$recipient['context'],'recipient_signature'=>$recipient['signature'],'body'=>'No network','_csrf'=>'invalid'];$controller->index();check(http_response_code()===403,'CSRF accepted');
$_POST['_csrf']='synthetic';$_POST['signature']=str_repeat('0',64);$controller->index();check(http_response_code()===403,'Forged form accepted');
$_POST['signature']=$page['fields']['signature'];$state=$ws->state(1,$_SESSION);$ws->select(1,2,$state['revision'],$_SESSION);$_GET=['tenant'=>'2'];$controller->index();check(http_response_code()===409,'Cross-tenant form accepted');
App\Auth\Auth::$view=true;$controller->index();check(http_response_code()===403,'View-as allowed');App\Auth\Auth::$view=false;
// Save/reload through the real administration controller, including signed user context.
$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>'1'];$_POST=[];http_response_code(200);
$configPage=json_decode($controller->settings(),true,512,JSON_THROW_ON_ERROR);
$_SERVER['REQUEST_METHOD']='POST';$_POST=$configPage['fields']+array_replace($settings,['token'=>'','sender'=>'NewSender'])+['_csrf'=>'synthetic'];
try{$controller->settings();throw new RuntimeException('Missing redirect');}catch(App\Http\Controller\SmsRedirect $e){check($e->getCode()===303,'Settings redirect');}
check($admin->settings(1)['sender']==='NewSender'&&$admin->settings(1)['token_cipher']===$cipher,'Settings save/reload loses token');
$key=$_SESSION['tenant_permission_form_key'];$userForm=PermissionFormContext::sign(['actor'=>1,'tenant'=>1,'user'=>2,'type'=>'sms_user','revision'=>4],$key);
$_POST=$userForm+['_csrf'=>'synthetic','view_others'=>'1'];
try{$controller->userPermissions();throw new RuntimeException('Missing redirect');}catch(App\Http\Controller\SmsRedirect $e){check(str_contains($e->getMessage(),'sms_saved=1'),'User redirect');}
check(!$a->rights(2,1)['send']&&$a->rights(2,1)['others'],'Controller did not persist independent grants');
$controller->userPermissions();check(http_response_code()===409,'Stale user form accepted');
// A locking write must see role revocation even when its connection holds an old read snapshot.
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction();$pdo->query('SELECT COUNT(*) FROM user_roles')->fetchColumn();
$other->exec('DELETE FROM user_roles WHERE user_id=1');fails(fn()=>$a->requireSend(1,1,true));$pdo->rollBack();
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');$other=null;
// Company lookup must retain tenant-local restrictions when the relation table is installed.
check(count($contacts->companies(1,1,'Synthetic'))===1,'Tenant company lookup');
foreach(['blocked','archived'] as $status){
 $pdo->prepare('INSERT INTO customer_tenant_relations(tenant_id,customer_id,status) VALUES(1,10,?)')->execute([$status]);
 check($contacts->companies(1,1,'Synthetic')===[],'Restricted company returned');
 check($contacts->search(1,1,10,'')===[],'Restricted contacts returned');
 check(count($contacts->companies(1,2,'Synthetic'))===1,'Restriction crossed tenant boundary');
 check(count($contacts->search(1,2,10,'Anna'))===1,'Contact restriction crossed tenant boundary');
 $pdo->exec('DELETE FROM customer_tenant_relations');
}
// Reproduce the production schema: SMS installed, customer/offer overlay not installed.
$pdo->exec('DROP TABLE customer_tenant_relations');
$_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
check(count($contacts->companies(1,1,'Synthetic'))===1,'Legacy company lookup');
check(count($contacts->companies(3,1,'Synthetic'))===1,'Legacy normal sender lookup');
check(count($contacts->search(3,1,10,'Anna'))===1,'Legacy normal sender contacts');
fails(fn()=>$contacts->companies(4,1,''));fails(fn()=>$contacts->search(4,1,10,''));
fails(fn()=>$contacts->companies(3,2,''));fails(fn()=>$contacts->search(3,2,10,''));
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');fails(fn()=>$contacts->companies(1,1,''));$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$pdo->exec('DELETE FROM role_permissions WHERE role_id=3 AND permission_id=1');
fails(fn()=>$contacts->companies(3,1,''));fails(fn()=>$contacts->search(3,1,10,''));
$pdo->exec('INSERT INTO role_permissions VALUES(3,1)');
fails(fn()=>$contacts->companies(1,1,str_repeat('a',201)),InvalidArgumentException::class);
check($contacts->companies(1,1,"' OR 1=1 --")===[],'Legacy SQL input');
check($contacts->search(1,1,10,'',12)===[],'Legacy wrong company contact');
check($contacts->search(1,1,10,'',14)===[],'Legacy archived contact');
$pdo->exec("ALTER TABLE customers ADD status VARCHAR(20), ADD default_processor_contact_id INT, ADD default_sales_contact_id INT");
$pdo->exec('UPDATE customers SET default_processor_contact_id=987,default_sales_contact_id=654 WHERE id=10');
$item=$contacts->companies(1,2,'Synthetic')[0];check($item['default_processor_contact_id']===0&&$item['default_sales_contact_id']===0,'Legacy private defaults exposed');
foreach(['archived','blocked'] as $status){
 $pdo->prepare('UPDATE customers SET status=? WHERE id=10')->execute([$status]);
 if($status==='archived')check($contacts->companies(1,1,'Synthetic')===[],'Legacy archived company returned');
 check($contacts->search(1,1,10,'Anna')===[],'Legacy restricted company contact');
 fails(fn()=>$contacts->requireContact(1,1,10,11,$r['identity']));
}
$pdo->exec("UPDATE customers SET status='active' WHERE id=10");
$beforeCalls=$calls;
$service->send(1,1,['request'=>bin2hex(random_bytes(16)),'revision'=>(int)$admin->settings(1)['revision']],$contact,'Legacy synthetic send');
check($calls===$beforeCalls+1,'Legacy send did not reach synthetic transport');
$_SESSION=[];$_GET=[];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
$state=$ws->state(1,$_SESSION);$ws->select(1,1,$state['revision'],$_SESSION);
http_response_code(200);$_GET=['kind'=>'company','q'=>'Synthetic','tenant'=>'1'];
$response=json_decode($controller->search(),true,512,JSON_THROW_ON_ERROR);
check(http_response_code()===200&&$response['items'][0]['id']===10,'Legacy company controller');
$_GET=['q'=>'Anna','customer'=>'10','tenant'=>'1'];
$response=json_decode($controller->search(),true,512,JSON_THROW_ON_ERROR);
check(isset($response['items'][0]['fields']['signature']),'Legacy signed contact controller');
// An enabled customer overlay with a broken schema must never fall back to shared data.
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
fails(fn()=>$contacts->companies(1,1,''));fails(fn()=>$contacts->search(1,1,10,''));
$response=json_decode($controller->search(),true,512,JSON_THROW_ON_ERROR);
check(http_response_code()===403&&isset($response['error']),'Missing active overlay should deny cleanly');
$_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
// Production audit must not replace the business ID or lose any provider result.
$revision=(int)$admin->settings(1)['revision'];
$untouched=$pdo->query('SELECT id,tenant_id,status,provider_code,transfer_id FROM tenant_sms_messages ORDER BY id')->fetchAll();
foreach([
 ['accepted',2000,'synthetic-accepted'],['queued',2001,'synthetic-queued'],
 ['simulated',2000,'synthetic-simulated'],['rejected',4003,null],['uncertain',null,null],
] as [$status,$code,$transfer]){
 $attempts=0;$request=['request'=>bin2hex(random_bytes(16)),'revision'=>$revision];
 $outcome=new SmsService($pdo,function()use(&$attempts,$status,$code,$transfer){$attempts++;return ['status'=>$status,'provider_code'=>$code,'transfer_id'=>$transfer];});
 $messageId=$outcome->send(1,1,$request,$contact,'Synthetic outcome '.$status);
 $q=$pdo->prepare('SELECT id,status,provider_code,transfer_id FROM tenant_sms_messages WHERE tenant_id=1 AND actor_id=1 AND request_id=?');$q->execute([$request['request']]);$message=$q->fetch();
 check((int)$message['id']===$messageId&&$message['status']===$status&&$message['provider_code']===$code&&$message['transfer_id']===$transfer,'SMS outcome or returned ID lost: '.$status);
 $q=$pdo->prepare("SELECT action,details FROM tenant_sms_audit WHERE tenant_id=1 AND subject_id=? ORDER BY id");$q->execute([$messageId]);$entries=$q->fetchAll();
 check(count($entries)===2&&$entries[0]['action']==='send_prepared'&&$entries[1]['action']==='send_result','Audit references wrong SMS: '.$status);
 check(json_decode($entries[1]['details'],true)===['status'=>$status,'provider_code'=>$code],'Audit outcome mismatch');
 check($outcome->send(1,1,$request,$contact,'Replay')===$messageId&&$attempts===1,'Outcome replay sent twice');
 if($audited){
  check((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='tenant_sms_messages' AND event_type='db.insert' AND id>=9000000")->fetchColumn()>0,'Real audit layer not exercised');
 }
}
foreach($untouched as $old){$q=$pdo->prepare('SELECT id,tenant_id,status,provider_code,transfer_id FROM tenant_sms_messages WHERE id=?');$q->execute([$old['id']]);check($q->fetch()===$old,'Unrelated message changed');}
// A failed result audit must keep the durable uncertain state, without resending.
$pdo->exec("CREATE TRIGGER deny_sms_result_audit BEFORE INSERT ON tenant_sms_audit FOR EACH ROW BEGIN IF NEW.action='send_result' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic result audit failure'; END IF; END");
$attempts=0;$request=['request'=>bin2hex(random_bytes(16)),'revision'=>$revision];
$outcome=new SmsService($pdo,function()use(&$attempts){$attempts++;return ['status'=>'accepted','provider_code'=>2000,'transfer_id'=>'synthetic-rollback'];});
$messageId=$outcome->send(1,1,$request,$contact,'Synthetic result rollback');
check($pdo->query('SELECT status FROM tenant_sms_messages WHERE id='.$messageId)->fetchColumn()==='uncertain','Failed result audit committed success');
check($outcome->send(1,1,$request,$contact,'Replay')===$messageId&&$attempts===1,'Failed result audit retried');
$pdo->exec('DROP TRIGGER deny_sms_result_audit');
// Dynamic sender: real signed controller save/reload, isolated tenant and no resend.
$otherTenantSettings=$admin->settings(2);$oldCipher=$admin->settings(1)['token_cipher'];
foreach([['alphanumeric',''],['alphanumeric','   '],['alphanumeric','WeConnect'],['international','+436640000001'],['alphanumeric','']] as [$senderType,$senderValue]){
 $_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>'1'];$_POST=[];
 $senderPage=json_decode($controller->settings(),true,512,JSON_THROW_ON_ERROR);
 $_SERVER['REQUEST_METHOD']='POST';$_POST=$senderPage['fields']+array_replace($settings,['sender'=>$senderValue,'sender_type'=>$senderType,'token'=>''])+['_csrf'=>'synthetic'];
 try{$controller->settings();throw new RuntimeException('Dynamic settings redirect missing');}catch(App\Http\Controller\SmsRedirect $e){check($e->getCode()===303,'Dynamic settings redirect');}
 $stored=$admin->settings(1);check($stored['sender']===trim($senderValue)&&$stored['sender_type']===$senderType,'Sender save/reload mismatch');
 check($stored['token_cipher']===$oldCipher&&$admin->settings(2)===$otherTenantSettings,'Sender change affected token or another tenant');
 $_SERVER['REQUEST_METHOD']='GET';$_POST=[];$reloaded=json_decode($controller->settings(),true,512,JSON_THROW_ON_ERROR);
 check($reloaded['values']['sender']===trim($senderValue)&&$reloaded['values']['sender_type']===$senderType,'Settings GET lost sender mode');
}
$revision=(int)$admin->settings(1)['revision'];
foreach([['international',''],['international','   '],['international','invalid'],['alphanumeric','name-too-long'],['unknown','']] as [$senderType,$senderValue]){
 fails(fn()=>$admin->saveSettings(1,1,$revision,array_replace($settings,['sender'=>$senderValue,'sender_type'=>$senderType,'token'=>''])),InvalidArgumentException::class);
 check((int)$admin->settings(1)['revision']===$revision,'Invalid sender saved');
}
fails(fn()=>$admin->saveSettings(2,1,$revision,array_replace($settings,['sender'=>'','token'=>''])));
fails(fn()=>$admin->saveSettings(4,1,$revision,array_replace($settings,['sender'=>'','token'=>''])));
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
fails(fn()=>$admin->saveSettings(1,1,$revision,array_replace($settings,['sender'=>'','token'=>''])));
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$dynamicCalls=0;$dynamic=new SmsService($pdo,function($config)use(&$dynamicCalls){
 $dynamicCalls++;check($config['sender']===''&&$config['sender_type']==='alphanumeric','Dynamic sender altered before transport');
 return ['status'=>'simulated','provider_code'=>2000,'transfer_id'=>'synthetic-dynamic'];
});
$request=['request'=>bin2hex(random_bytes(16)),'revision'=>$revision];
$dynamicId=$dynamic->send(1,1,$request,$contact,'Synthetic dynamic sender');
check($pdo->query('SELECT sender FROM tenant_sms_messages WHERE id='.$dynamicId)->fetchColumn()==='','History invented a dynamic sender');
check($dynamic->send(1,1,$request,$contact,'Replay')===$dynamicId&&$dynamicCalls===1,'Dynamic sender resent');
fails(fn()=>$dynamic->send(1,1,['request'=>bin2hex(random_bytes(16)),'revision'=>$revision-1],$contact,'Stale'),PermissionConflict::class);
check($dynamicCalls===1,'Stale sender configuration sent');
$audit=json_encode($pdo->query('SELECT * FROM tenant_sms_audit')->fetchAll());check(!str_contains($audit,'SYNTHETIC-TOKEN')&&!str_contains($audit,'Test message'),'Audit secret/body leak');
echo ($audited?"AuditedPDO":"PDO")." SMS: tenant isolation, independent grants, live revocation, contacts, stale forms/settings, encrypted secrets, atomic audit, duplicate/uncertain sends, provider outcomes and controller checks passed. No network traffic.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
