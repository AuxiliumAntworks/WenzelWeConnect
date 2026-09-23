<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Tenancy\{TenantCustomerDefaults,PermissionConflict,PermissionFormContext};
use App\Http\Controller\CustomerDefaultsController;
use App\Services\CustomerPaymentTermsService;
function checkDefaults(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function failsDefaults(callable $fn, string $type): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw $e; }
    throw new RuntimeException('Expected '.$type);
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkDefaults(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkDefaults(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkDefaults(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_customer_defaults_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(90),access_enabled INT)');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30))');
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
    $pdo->exec('CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(90) PRIMARY KEY,setting_value VARCHAR(90),is_active INT)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'other','Other',1),(3,'new','New',0)");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','SYSADMIN')");
    $pdo->exec('INSERT INTO user_roles VALUES(3,1)');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,2,'active')");
    $pdo->exec("INSERT INTO offer_settings VALUES('customer_default_payment_terms_days','45',1),('customer_default_invoice_cycle_days','60',1)");
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/346_tenant_customer_defaults.sql');
    $migrate=static function()use($migration,$pdo):void {foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);};
    $migrate();$service=new TenantCustomerDefaults($pdo);
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $key=TenantCustomerDefaults::KEYS;
    checkDefaults($service->load(1)[$key[0]]===45 && $service->load(1)[$key[1]]===60,'Legacy Wenzel values lost');
    checkDefaults($service->load(2)[$key[0]]===30 && $service->load(3)[$key[1]]===30,'Global values leaked to other tenants');
    checkDefaults(count($service->contexts(1))===1 && count($service->contexts(3))===3,'Settings candidate boundary');
    failsDefaults(fn()=>$service->authorize(1,2),DomainException::class);
    failsDefaults(fn()=>$service->save(1,2,0,[$key[0]=>'0',$key[1]=>'3650']),DomainException::class);
    $service->save(1,1,1,[$key[0]=>'0',$key[1]=>'3650']);
    $service->save(2,2,0,[$key[0]=>'14',$key[1]=>'21']);
    checkDefaults(CustomerPaymentTermsService::defaultDays($key[0],30,1)===0 && CustomerPaymentTermsService::defaultDays($key[0],30,2)===14,'Runtime tenant isolation or zero lost');
    $migrate();checkDefaults($service->load(1)[$key[0]]===0,'Migration overwrote saved values');
    failsDefaults(fn()=>$service->save(1,1,1,[$key[0]=>'7',$key[1]=>'7']),PermissionConflict::class);
    foreach(['-1','3651','1.5','1e2','',[],"12\n13"] as $bad)failsDefaults(fn()=>$service->save(1,1,2,[$key[0]=>$bad,$key[1]=>'7']),InvalidArgumentException::class);
    $pdo->exec("CREATE TRIGGER defaults_audit_failure BEFORE INSERT ON tenant_customer_defaults_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test failure'");
    failsDefaults(fn()=>$service->save(2,2,1,[$key[0]=>'7',$key[1]=>'7']),PDOException::class);
    checkDefaults($service->load(2)[$key[0]]===14 && $service->load(2)['revision']===1,'Audit failure did not roll back');
    $pdo->exec('DROP TRIGGER defaults_audit_failure');
    $pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=2");
    failsDefaults(fn()=>$service->save(2,2,1,[$key[0]=>'7',$key[1]=>'7']),DomainException::class);
    $service->save(3,3,0,[$key[0]=>'10',$key[1]=>'20']);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    failsDefaults(fn()=>$service->save(3,3,1,[$key[0]=>'7',$key[1]=>'7']),DomainException::class);
    $context=['actor'=>1,'tenant'=>1,'type'=>'customer_defaults','workspace'=>'a','expected'=>2];
    $fields=PermissionFormContext::sign($context,'test-secret');
    $verified=PermissionFormContext::verify($fields['context'],$fields['signature'],'test-secret',1);
    CustomerDefaultsController::verifyContext($verified,1,'a');
    failsDefaults(fn()=>CustomerDefaultsController::verifyContext($verified,2,'a'),PermissionConflict::class);
    failsDefaults(fn()=>CustomerDefaultsController::verifyContext($verified,1,'b'),PermissionConflict::class);
    failsDefaults(fn()=>PermissionFormContext::verify($fields['context'].'x',$fields['signature'],'test-secret',1),DomainException::class);
    checkDefaults((int)$pdo->query('SELECT COUNT(*) FROM tenant_customer_defaults_audit')->fetchColumn()===3,'Unexpected audit count');
    checkDefaults($pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='customer_default_payment_terms_days'")->fetchColumn()==='45','Global legacy store modified');
    echo "Tenant customer defaults: migration, isolation, authorization, validation, conflicts, signed context and rollback passed.\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
