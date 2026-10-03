<?php
declare(strict_types=1);
namespace App\Core { final class Audit { public static function log(string $event, mixed ...$arguments): void {} } }
namespace {
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{TenantMailTemplateStore as Store,TenantMailTemplateAdministration as Admin,TenantMailTemplateActivation as Activation,SettingsReader,OfferSettingStore};
use App\Database\MigrationRunner;
use App\Services\{MailFooterCatalog,MailFooterService,MailTemplateSettingsService,SystemMailTemplateService};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $action,string $class):void{try{$action();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$class);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_mail_footers_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
$pdo->exec('USE `'.$db.'`');
foreach([
"CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))",
"CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))",
"CREATE TABLE user_roles(user_id INT,role_id INT)",
"CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))",
"CREATE TABLE role_permissions(role_id INT,permission_id INT)",
"CREATE TABLE app_tenants(id BIGINT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(100),access_enabled TINYINT)",
"CREATE TABLE user_tenant_memberships(user_id INT,tenant_id BIGINT UNSIGNED,status VARCHAR(20))",
"CREATE TABLE tenant_operation_primary(id INT PRIMARY KEY,tenant_id BIGINT UNSIGNED)",
"CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,is_active TINYINT)",
"INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')",
"INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'superadmin','Superadmin')",
"INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3)",
"INSERT INTO permissions VALUES(1,'settings.mail')",
"INSERT INTO role_permissions VALUES(2,1)",
"INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel',1),(22,'other','Other tenant',1),(33,'setup','Setup tenant',0)",
"INSERT INTO tenant_operation_primary VALUES(1,11)",
"INSERT INTO user_tenant_memberships VALUES(2,22,'active'),(4,22,'active')",
] as $sql)$pdo->exec($sql);

$ref=new ReflectionProperty(App\Core\Database::class,'pdo');$ref->setValue(null,$pdo);

$catalog=new MailFooterCatalog($pdo);
check(!$catalog->ready(),'Missing migration detected without altering templates');
check(MailFooterService::attach('original','offer_mail_default',11,$pdo)==='original','No migration preserves output');
for($pass=0;$pass<2;$pass++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/375_global_mail_footers.sql')) as $sql)$pdo->exec($sql);
$body=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<small><b>{company.name}</b></small><br>{{company.address}}<br>{company.email}']],['type'=>'paragraph','data'=>['text'=>'<a href="{company.url}">Mehr erfahren</a>']]]],JSON_THROW_ON_ERROR);
$id=$catalog->save(1,0,0,'Gemeinsam',$body);check(json_decode($catalog->find($id)['body'],true)===json_decode($body,true),'Editor JSON roundtrip');
rejected(fn()=>$catalog->save(2,0,0,'Verboten',$body),DomainException::class);
rejected(fn()=>$catalog->save(3,0,0,'Gesperrt',$body),DomainException::class);
rejected(fn()=>$catalog->save(4,0,0,'Superadmin',$body),DomainException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>$catalog->save(1,$id,1,'Entzogen',$body),DomainException::class);$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
rejected(fn()=>$catalog->save(1,$id,0,'Stale',$body),App\Tenancy\PermissionConflict::class);
check(count($catalog->all())===1,'Rejected writes did not add rows');
$pdo->exec("CREATE TABLE tenant_company_contacts(tenant_id BIGINT PRIMARY KEY,central_json LONGTEXT,branches_json LONGTEXT,pdf_title VARCHAR(255),page_break_mode VARCHAR(30),revision INT DEFAULT 0)");
$pdo->exec('CREATE TABLE tenant_company_contact_audit(id INT PRIMARY KEY)');
$insert=$pdo->prepare('INSERT INTO tenant_company_contacts(tenant_id,central_json) VALUES(?,?)');
foreach([11=>'Alpha & <GmbH>',22=>'Beta Logistik'] as $tenant=>$name)$insert->execute([$tenant,json_encode(['company_name'=>$name,'street'=>'Straße 1','zip'=>'1010','city'=>'Wien','country'=>'AT','email'=>'office'.$tenant.'@example.test','website'=>'https://tenant'.$tenant.'.example.test/path?x=1&y=2'])]);
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['offer_mail_default_footer_choice',(string)$id]);
$a=MailFooterService::resolve('offer_mail_default',11,$pdo);
check(str_contains($a['html'],'<small><b>Alpha'),'Small text remains in final footer HTML');
check(str_contains($a['html'],'Alpha &amp; &lt;GmbH&gt;') && str_contains($a['html'],'Österreich'),'Tenant values escaped and country spelled out');
echo "editorjs_small_text_mariadb_test: persistence, reload, tenant-variable resolution, safe HTML and text passed\n";
} finally { $ref->setValue(null,null); $pdo->exec('DROP DATABASE `'.$db.'`'); }
}
