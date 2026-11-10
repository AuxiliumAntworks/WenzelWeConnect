<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_membership_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL,name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active','Admin','admin'),(2,'active','User <test>','user'),(3,'locked','Locked','locked'),(4,'active','Other','other')");
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql','tenant-registry-administration.sql','tenant-membership-administration.sql','tenant-domains.sql'] as $file){
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1),(3)');
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,1,'viewer','Lesend'),(2,1,'sales','Kundenbetreuer'),(3,2,'viewer','Andere Rolle')");
    $service=new App\Tenancy\TenantMembershipAdministration($pdo);
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);};
    $version=fn($t,$u)=>$service::version($service->load(1,$t,$u)['state']);
    $fails(fn()=>$service->load(2,1),DomainException::class);
    $fails(fn()=>$service->load(3,1),DomainException::class);
    $initial=$version(1,2);
    $fails(fn()=>$service->save(2,1,2,$initial,'active',[1]),DomainException::class);
    $fails(fn()=>$service->save(1,1,1,$version(1,1),'disabled',[]),DomainException::class);
    $fails(fn()=>$service->save(1,1,3,$version(1,3),'active',[1]),DomainException::class);
    $fails(fn()=>$service->save(1,1,2,$initial,'active',[3]),DomainException::class);
    $service->save(1,1,2,$initial,'active',[1]);
    $fails(fn()=>$service->save(1,1,2,$initial,'disabled',[]),App\Tenancy\PermissionConflict::class);
    $p=$service->load(1,1,2);repairAssert($p['state']['roles']===[1]&&count($p['membership_history'])===1,'Assignment/audit missing');
    $service->save(1,1,2,$version(1,2),'active',[1]);repairAssert(count($service->load(1,1,2)['membership_history'])===1,'No-op audit');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,1,'offers',1)");
    $service->save(1,1,2,$version(1,2),'disabled',[1,2]);
    $p=$service->load(1,1,2);repairAssert($p['state']['status']==='disabled'&&$p['state']['roles']===[1,2]&&$p['override_count']===1,'Disable modified exceptions');
    $service->save(1,2,2,$version(2,2),'active',[3]);
    repairAssert((int)$pdo->query('SELECT access_enabled FROM app_tenants WHERE id=2')->fetchColumn()===0,'Membership activated tenant');
    // Decision 09.11.2026: one tenant per user. A second active tenant is refused; role changes of the active
    // membership stay possible.
    $fails(fn()=>$service->save(1,1,2,$version(1,2),'active',[1]),DomainException::class);
    repairAssert($service->load(1,1,2)['state']['status']==='disabled','Second tenant activated');
    $service->save(1,2,2,$version(2,2),'active',[]);$service->save(1,2,2,$version(2,2),'active',[3]);
    repairAssert($service->load(1,2,2)['state']['roles']===[3],'Role change of the active membership refused');
    $pdo->exec("CREATE TRIGGER membership_audit_failure BEFORE INSERT ON tenant_membership_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit failure'");
    $fails(fn()=>$service->save(1,1,2,$version(1,2),'disabled',[]),PDOException::class);
    $fails(fn()=>$service->save(1,1,4,$version(1,4),'active',[1]),PDOException::class);
    $p=$service->load(1,1,2);repairAssert($p['state']['status']==='disabled'&&$p['state']['roles']===[1,2],'Audit failure did not rollback');
    repairAssert($service->load(1,1,4)['state']['status']==='unassigned','Audit failure left membership');
    echo "Memberships: authorization, self-protection, account/tenant/role boundaries, one tenant per user, revision conflicts, no-op, preserved exceptions, audit and rollback passed.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
