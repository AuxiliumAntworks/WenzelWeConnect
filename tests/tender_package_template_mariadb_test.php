<?php
declare(strict_types=1);
namespace App\Core { final class Audit { public static function log(string $event, mixed ...$arguments): void {} } }
namespace {
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{TenantMailTemplateStore as Store,TenantMailTemplateAdministration as Admin,TenantMailTemplateActivation as Activation,SettingsReader,OfferSettingStore};
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $action,string $class):void{try{$action();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$class);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_package_templates_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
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
$pdo->exec("ALTER TABLE offer_settings ADD setting_type VARCHAR(30), ADD label VARCHAR(190), ADD description TEXT, ADD created_at DATETIME, ADD updated_at DATETIME");
$package=['tenant_id'=>11,'title'=>'Test & <Titel>','tenant_name'=>'Firma A','expires_at'=>'2026-10-16 09:52:00'];
$service=new App\Services\TenderPackageTemplateService($pdo);
$input=[];foreach(Store::catalog() as $key=>$meta)$input[$key]=(string)$meta['default'];
$input['tender_package_heading']='Unterlagen';
$input['tender_package_body']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{tender.title}</b> · {company.name} · {download.expires_at}']]]]);
App\Services\MailTemplateSettingsService::save($pdo,$input,1);
check($service->forPackage($package)['heading']==='Unterlagen','Legacy save and read uses explicit owner');
check(str_contains($service->forPackage($package)['body_html'],'<b>Test &amp; &lt;Titel&gt;</b>'),'Saved editor renders and substitutes safely');
$other=$package;$other['tenant_id']=22;
check($service->forPackage($other)['heading']!=='Unterlagen','Legacy template cannot cross tenants');
$cleared=$input;$cleared['tender_package_body']='';
App\Services\MailTemplateSettingsService::save($pdo,$cleared,1);
check($service->forPackage($package)['body_html']==='','Empty optional text survives legacy save');
App\Services\MailTemplateSettingsService::save($pdo,$input,1);
$old=$input;foreach(array_keys(App\Services\TenderPackageTemplateService::settingsGroup()['fields']) as $key)unset($old[$key]);
App\Services\MailTemplateSettingsService::save($pdo,$old,1);
check($service->forPackage($package)['heading']==='Unterlagen','Old form cannot reset new fields');
rejected(fn()=>App\Services\MailTemplateSettingsService::save($pdo,$input,3),InvalidArgumentException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
rejected(fn()=>App\Services\MailTemplateSettingsService::save($pdo,$input,1),InvalidArgumentException::class);
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql)$pdo->exec($sql);
(new Activation($pdo))->activate(1);
$admin=new Admin($pdo);
$base=$input;$base['tender_package_heading']='Gemeinsame Unterlagen';
$admin->save(1,0,1,1,$base);
check($service->forPackage($package)['heading']==='Unterlagen','Activation preserves legacy custom template');
check($service->forPackage($other)['heading']==='Gemeinsame Unterlagen','Other tenant inherits base');
foreach(Store::catalog() as $key=>$meta)$input['sources'][$key]='base';
$input['sources']['tender_package_heading']='own';$input['tender_package_heading']='Mandant B';
$input['sources']['tender_package_body']='own';
$admin->save(2,22,0,2,$input);
check($service->forPackage($other)['heading']==='Mandant B','Member saves own tenant and reloads');
check(str_contains($service->forPackage($other)['body_html'],'<b>Test &amp; &lt;Titel&gt;</b>'),'Editor JSON persists through tenant save');
check($service->forPackage($package)['heading']==='Unterlagen','Other tenant unaffected');
rejected(fn()=>$admin->save(2,11,1,2,$input),DomainException::class);
$stale=$input;unset($stale['tender_package_body']);
rejected(fn()=>$admin->save(2,22,1,2,$stale),InvalidArgumentException::class);
check($service->forPackage($other)['heading']==='Mandant B','Incomplete form cannot reset template');
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");
rejected(fn()=>$admin->save(2,22,1,2,$input),DomainException::class);
$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$input['sources']['tender_package_heading']='base';$admin->save(2,22,1,2,$input);
check($service->forPackage($other)['heading']==='Gemeinsame Unterlagen','Inheritance restored');
echo "Download template legacy and tenant save/reload, isolation, inheritance, old forms and live rights passed.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}

}
