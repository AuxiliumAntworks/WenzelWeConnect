<?php
declare(strict_types=1);
namespace App\Services {
    // Token exchange is deliberately intercepted. No Microsoft or mail network traffic.
    final class M365ConnectionTokenService {
        public static mixed $duringRefresh=null;
        public static int $calls=0;
        public static function accessToken(\PDO $pdo,int $actor,int $connection):string {
            self::$calls++;
            if(self::$duringRefresh)(self::$duringRefresh)();
            return 'SYNTHETIC-ACCESS-TOKEN';
        }
    }
}
namespace App\Auth {
 final class Auth {
  public static int $actor=1; public static bool $viewAs=false; public static bool $impersonation=false;
  public static function requireLogin():void{}
  public static function user():array{return ['id'=>self::$actor];}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return self::$impersonation;}
 }
}
namespace App\Core {final class Database {public static \PDO $test;public static function pdo():\PDO{return self::$test;}}}
namespace App\Http\Controller {
 final class TestRedirect extends \RuntimeException {}
 abstract class AbstractController {
  protected function redirect(string $url,int $status=302):never{throw new TestRedirect($url,$status);}
  protected function render(string $view,array $data=[]):string{return json_encode($data,JSON_THROW_ON_ERROR);}
 }
}
namespace {
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function csrf_check():void{if(($_POST['_csrf']??'')!=='SYNTHETIC-CSRF')throw new \DomainException('CSRF');}
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Tenancy\{TenantM365SenderAccess as Access,TenantM365SenderAdministration as Admin,PermissionConflict};
use App\Services\M365ConnectionTokenService as Token;
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function denied(callable $fn,string $class=DomainException::class):void{try{$fn();}catch(Throwable $e){check($e instanceof $class,'Wrong failure '.get_class($e).': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);}
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-contactgroups_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'-offer-transition-[a-z0-9_]+$~D',$runtime)===1,'Unsafe test runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_sender_grants_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
$pdo->exec('USE `'.$db.'`');
$pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO users VALUES(1,'active','System Admin'),(2,'active','Member'),(3,'locked','Locked Admin'),(4,'active','Superadmin'),(5,'active','Foreign'),(6,'active','Mail Administrator'),(7,'active','Read Administrator')");
require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)');
foreach(['tenant-foundation.sql','tenant-operation-settings.sql'] as $f)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$f)) as $sql)$pdo->exec($sql);
$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id IN(1,2)");
$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,1,'active'),(2,2,'active'),(4,1,'active'),(5,2,'active')");
$pdo->exec("INSERT INTO tenant_operation_permissions VALUES(6,1,'mail',1),(7,1,'mail',0)");
// Real Microsoft table definitions, excluding unrelated lead/mail-log ALTERs.
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/162_m365_multi_accounts_mailboxes.sql')) as $sql){
    if(preg_match('/(?:CREATE TABLE IF NOT EXISTS|ALTER TABLE|UPDATE) user_m365_/', $sql))$pdo->exec($sql);
}
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/196_m365_mailbox_graph_id.sql')) as $sql)$pdo->exec($sql);
foreach([1,2,3,4,5] as $id){
    $pdo->prepare('INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,granted_scopes,created_at,updated_at) VALUES(?,?,\'shared-entra\',?,?,?,\'Mail.Send Mail.Send.Shared\',NOW(),NOW())')->execute([$id,$id,'ms-user-'.$id,'user'.$id.'@example.invalid','Account '.$id]);
    $pdo->prepare('INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,can_send,created_at,updated_at) VALUES(?,?,?,?,1,NOW(),NOW())')->execute([$id,$id,'user'.$id.'@example.invalid','Mailbox '.$id]);
}
$pdo->exec("INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,mailbox_type,can_send,created_at,updated_at) VALUES(22,2,'shared@example.invalid','Shared','shared',1,NOW(),NOW())");
$access=new Access($pdo);$admin=new Admin($pdo);
check(!Access::ready($pdo)&&!Admin::available($pdo,1,1),'Missing schema advertised');
check(!Admin::menuVisible($pdo,1),'Settings entry without schema');
denied(fn()=>$access->options(2,1));
$schema=file_get_contents(dirname(__DIR__).'/_database/migrations/383_tenant_m365_sender_grants.sql');
$installer=new App\Tenancy\TenantM365SenderSchema($pdo,dirname(__DIR__));
$inspection=$installer->inspect();check(!$inspection['schema_ready']&&!$inspection['automatic_grants'],'Wrong installation preview');
denied(fn()=>$installer->install(str_repeat('0',64)),RuntimeException::class);
check(!Access::ready($pdo),'Mismatched installer hash created table');
check($installer->install($inspection['schema_sha256'])['created'],'First installation failed');
check(!$installer->install($inspection['schema_sha256'])['created'],'Repeated installation rewrites schema');
check(Access::ready($pdo),'Schema missing');
// Nutzerauftrag 26.11.2026: settings entry follows the page access rule (sysadmin or mail administration right).
foreach([1=>true,6=>true,7=>true,2=>false,3=>false,4=>false,5=>false,0=>false] as $actor=>$visible)check(Admin::menuVisible($pdo,$actor)===$visible,'Settings entry visibility for actor '.$actor);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');check(!Admin::menuVisible($pdo,1),'Settings entry after sysadmin revocation');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$pdo->exec("UPDATE users SET status='locked' WHERE id=6");check(!Admin::menuVisible($pdo,6),'Settings entry for locked mail administrator');$pdo->exec("UPDATE users SET status='active' WHERE id=6");
check((int)$pdo->query('SELECT COUNT(*) FROM tenant_m365_sender_grants')->fetchColumn()===0,'Automatic grant');
$baseline=$pdo->query('SELECT * FROM user_m365_connections ORDER BY id')->fetchAll();
check($access->options(2,1)===[]&&$access->options(2,2)===[],'Ungrantable default');
check(array_column($access->options(1,3),'id')===[1],'Sysadmin without membership/grant cannot select own mailbox');
denied(fn()=>$access->requireSender(1,1,2)); // sysadmin cannot borrow another Microsoft account
check($access->options(3,1)===[],'Locked sysadmin allowed');
check($access->options(4,1)===[],'Superadmin bypass');
$panel=$admin->load(6,1);$candidateIds=array_column($panel['rows'],'id');sort($candidateIds);check($candidateIds===[2,4,22],'Tenant candidate leak');
check(Admin::available($pdo,7,1)&&!Admin::available($pdo,2,1),'Administrative read boundary');
denied(fn()=>$admin->load(6,2));
$row=static function(int $tenant,int $mailbox)use($admin):array{return array_column($admin->load(1,$tenant)['rows'],null,'id')[$mailbox];};
$change=static function(int $actor,int $tenant,int $mailbox,bool $allow)use($row,$admin):bool{$r=$row($tenant,$mailbox);return $admin->change($actor,$tenant,$mailbox,(int)$r['revision'],$r['identity'],$allow);};
$r=$row(1,2);
foreach([2,3,4,7] as $actor)denied(fn()=>$admin->change($actor,1,2,0,$r['identity'],true));
check($change(6,1,2,true),'Grant failed');
check(array_column($access->options(2,1),'id')===[2]&&$access->options(2,2)===[],'Grant crosses tenant');
check(!$change(6,1,2,true),'Same grant creates new revision');
denied(fn()=>$admin->change(6,1,2,0,$r['identity'],false),PermissionConflict::class);
denied(fn()=>$access->requireSender(2,1,22)); // no fallback to permitted personal mailbox
check($access->withToken(2,1,2)['access_token']==='SYNTHETIC-ACCESS-TOKEN','Token context missing');
$r=$row(1,2);$pdo->exec("UPDATE user_m365_mailboxes SET mailbox_address='changed@example.invalid' WHERE id=2");
check($access->options(2,1)===[],'Identity drift retained grant');
denied(fn()=>$admin->change(6,1,2,(int)$r['revision'],$r['identity'],true),PermissionConflict::class);
check($change(6,1,2,true),'Explicit new identity grant');
foreach([
    ["UPDATE users SET status='locked' WHERE id=2","UPDATE users SET status='active' WHERE id=2"],
    ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=1","UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=1"],
    ["UPDATE user_m365_connections SET connection_status='error' WHERE id=2","UPDATE user_m365_connections SET connection_status='connected' WHERE id=2"],
    ["UPDATE user_m365_connections SET granted_scopes='Mail.Read' WHERE id=2","UPDATE user_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared' WHERE id=2"],
    ["UPDATE user_m365_mailboxes SET can_send=0 WHERE id=2","UPDATE user_m365_mailboxes SET can_send=1 WHERE id=2"],
    ["UPDATE user_m365_mailboxes SET is_enabled=0 WHERE id=2","UPDATE user_m365_mailboxes SET is_enabled=1 WHERE id=2"],
    ["UPDATE app_tenants SET access_enabled=0 WHERE id=1","UPDATE app_tenants SET access_enabled=1 WHERE id=1"],
] as [$disable,$restore]){$pdo->exec($disable);denied(fn()=>$access->requireSender(2,1,2));$pdo->exec($restore);check((int)$access->requireSender(2,1,2)['id']===2,'Restore not visible');}
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');check($access->options(1,1)===[],'Stale Sysadmin role');denied(fn()=>$admin->load(1,1));$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
// A caller may already hold an older REPEATABLE READ snapshot. The locked check must see role revocation.
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction();$pdo->query('SELECT COUNT(*) FROM user_roles')->fetchColumn();
$other->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$access->requireSender(1,1,1,true));$pdo->rollBack();
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');$other=null;
$pdo->exec('UPDATE tenant_operation_permissions SET can_write=0 WHERE user_id=6');denied(fn()=>$change(6,1,2,false));$pdo->exec('UPDATE tenant_operation_permissions SET can_write=1 WHERE user_id=6');
check($change(6,1,22,true),'Shared grant failed');
$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send' WHERE id=2");
check(array_column($access->options(2,1),'id')===[2],'Shared scope not checked');$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared' WHERE id=2");
$pdo->beginTransaction();check((int)$access->requireSender(2,1,2,true)['id']===2,'Locked check');denied(fn()=>$access->withToken(2,1,2),LogicException::class);$pdo->rollBack();
denied(fn()=>$access->requireSender(2,1,2,true),LogicException::class);
Token::$duringRefresh=fn()=>$change(6,1,2,false);denied(fn()=>$access->withToken(2,1,2));Token::$duringRefresh=null;
$calls=Token::$calls;denied(fn()=>$access->withToken(2,1,2));check(Token::$calls===$calls,'Revoked grant refreshed tokens');
check($change(6,1,2,true),'Regrant failed');
Token::$duringRefresh=fn()=>$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Read' WHERE id=2");denied(fn()=>$access->withToken(2,1,2));Token::$duringRefresh=null;$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared' WHERE id=2");
$pdo->exec("CREATE TRIGGER deny_sender_audit BEFORE INSERT ON tenant_operation_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
denied(fn()=>$change(6,1,2,false),PDOException::class);check((int)$access->requireSender(2,1,2)['id']===2,'Audit failure partially revoked');$pdo->exec('DROP TRIGGER deny_sender_audit');
$pdo->exec('UPDATE user_m365_mailboxes SET connection_id=999 WHERE id=22');
check(!$row(1,22)['eligible'],'Orphaned connection missing from revocation panel');
$pdo->exec('UPDATE user_m365_mailboxes SET connection_id=2 WHERE id=22');
$pdo->exec('DELETE FROM user_m365_mailboxes WHERE id=22');check(!$row(1,22)['eligible'],'Deleted mailbox cannot be revoked');check($change(6,1,22,false),'Orphan revocation failed');
$pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='different-account' WHERE id=2");denied(fn()=>$access->requireSender(2,1,2));$pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='ms-user-2' WHERE id=2");
check($change(6,1,2,false),'Revocation failed');
$before=$pdo->query('SELECT * FROM tenant_m365_sender_grants ORDER BY tenant_id,mailbox_id')->fetchAll();
foreach(MigrationRunner::splitStatements($schema) as $sql)$pdo->exec($sql);
check($before===$pdo->query('SELECT * FROM tenant_m365_sender_grants ORDER BY tenant_id,mailbox_id')->fetchAll(),'Repeated schema changes grants');
check($baseline===$pdo->query('SELECT * FROM user_m365_connections ORDER BY id')->fetchAll(),'Sender checks changed Microsoft account');
$audit=json_encode($pdo->query('SELECT before_values,after_values FROM tenant_operation_audit')->fetchAll());check(!str_contains($audit,'SYNTHETIC-ACCESS-TOKEN')&&!str_contains($audit,'@example.invalid'),'Audit contains secrets or address copies');
$pdo->exec('ALTER TABLE tenant_m365_sender_grants ADD unexpected INT');
denied(fn()=>$installer->inspect(),RuntimeException::class);
$pdo->exec('ALTER TABLE tenant_m365_sender_grants DROP COLUMN unexpected');
check($installer->inspect()['schema_ready'],'Schema verification after fixture restoration');
// Exercise the actual controller's signed GET/POST boundary with the same native database.
App\Core\Database::$test=$pdo;$_SESSION=[];$_GET=['tenant'=>'1'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
$controller=new App\Http\Controller\TenantM365SenderController();
$get=static function()use($controller):array{$_SERVER['REQUEST_METHOD']='GET';http_response_code(200);return json_decode($controller->index(),true,512,JSON_THROW_ON_ERROR);};
$panel=$get();$form=array_column($panel['panel']['rows'],null,'id')[2]['fields'];
$post=static function(array $fields,string $operation)use($controller):string{$_SERVER['REQUEST_METHOD']='POST';$_POST=$fields+['operation'=>$operation,'_csrf'=>'SYNTHETIC-CSRF'];http_response_code(200);return $controller->index();};
$bad=$form;$bad['signature']=str_repeat('0',64);$post($bad,'allow');check(http_response_code()===403,'Forged signature accepted');
$_GET=['tenant'=>'2'];$post($form,'allow');check(http_response_code()===403,'Cross-tenant form accepted');$_GET=['tenant'=>'1'];
App\Auth\Auth::$actor=6;$post($form,'allow');check(http_response_code()===403,'Cross-actor form accepted');App\Auth\Auth::$actor=1;
$post($form+['_csrf'=>'wrong'],'allow');check(http_response_code()===403,'CSRF check omitted');
App\Auth\Auth::$viewAs=true;$post($form,'allow');check(http_response_code()===403,'View-as writes');App\Auth\Auth::$viewAs=false;
App\Auth\Auth::$impersonation=true;$post($form,'allow');check(http_response_code()===403,'Impersonation writes');App\Auth\Auth::$impersonation=false;
try{$post($form,'allow');throw new RuntimeException('Missing successful redirect');}catch(App\Http\Controller\TestRedirect $e){check($e->getCode()===303&&$e->getMessage()==='/system/settings/mail-senders?tenant=1&saved=1','Wrong redirect');}
check((int)$access->requireSender(2,1,2)['id']===2,'Controller grant not persisted');
$post($form,'revoke');check(http_response_code()===409,'Stale form not rejected');
$panel=$get();$form=array_column($panel['panel']['rows'],null,'id')[2]['fields'];
try{$post($form,'revoke');throw new RuntimeException('Missing revoke redirect');}catch(App\Http\Controller\TestRedirect $e){}
denied(fn()=>$access->requireSender(2,1,2));
App\Auth\Auth::$actor=7;$panel=$get();check(!$panel['panel']['target']['can_write'],'Read-only admin shown as writer');$form=array_column($panel['panel']['rows'],null,'id')[2]['fields'];$post($form,'allow');check(http_response_code()===403,'Read-only direct POST allowed');
App\Auth\Auth::$actor=2;$_SERVER['REQUEST_METHOD']='GET';$controller->index();check(http_response_code()===403,'Regular user loaded admin page');
echo "Postfachfreigaben: explizite Zuordnung/Widerruf, Tenant/Owner, Sysadmin/Rollenentzug, gesperrte Konten, Shared-Scope, Identitätswechsel, stale Formular, atomarer Audit, Wiederholung, Refresh-Rennen erfolgreich. Keine Netzwerkzugriffe.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
