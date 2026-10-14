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
$runtime = getenv('WECONNECT_LEAD_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid),'Unexpected runtime');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_user_primary_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL,name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(100),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active','Admin','admin'),(2,'active','User <test>','user'),(3,'locked','Locked','locked'),(4,'active','Other','other')");
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql','tenant-registry-administration.sql','tenant-membership-administration.sql','tenant-domains.sql'] as $file){
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1),(3)');
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,1,'viewer','Lesend'),(2,1,'sales','Kundenbetreuer'),(3,2,'viewer','Andere Rolle')");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/387_user_primary_tenant.sql')) as $sql)$pdo->exec($sql);
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)');
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,0)');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $service=new App\Tenancy\UserTenantAssignment($pdo);
    $save=static function(int $actor,int $user,array $allowed,int $primary,?string $expected=null) use($pdo,$service):void {
        $expected??=$service::version($service->snapshot($user));
        $pdo->beginTransaction();
        try {$service->save($actor,$user,$expected,$allowed,$primary);$pdo->commit();}
        catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    };
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);};
    $fails(fn()=>$save(2,2,[1],1),DomainException::class);
    $fails(fn()=>$save(3,2,[1],1),DomainException::class);
    $save(1,2,[1,2],2);
    repairAssert($service->page(1,2)['allowed']===[1,2] && $service->page(1,2)['primary']===2,'User assignments not saved');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_user_roles WHERE user_id=2')->fetchColumn()===0,'Membership implicitly granted business roles');
    $workspace=new App\Tenancy\TenantWorkspace($pdo);
    $session=[];$state=$workspace->state(2,$session);
    repairAssert((int)$state['current']['id']===2,'Primary tenant not used on first login');
    $workspace->select(2,1,$state['revision'],$session);
    repairAssert((int)$workspace->state(2,$session)['current']['id']===1,'In-session selection was overridden by primary');
    // Actual central login grant resets the preference for the next authenticated session.
    $_ENV['TENANT_WORKSPACE_UI']='0';
    App\Tenancy\TenantLoginAccess::guardGrant($pdo,2,[],$session);
    repairAssert((int)$workspace->state(2,$session)['current']['id']===2,'New login retained last selection instead of primary');
    $stale=$service::version($service->snapshot(2));
    $save(1,2,[1,2],1);
    $fails(fn()=>$save(1,2,[1],1,$stale),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$save(1,2,[1],2),DomainException::class);
    $fails(fn()=>$save(1,2,[1,999],1),DomainException::class);
    $fails(fn()=>$save(1,2,[1],0),DomainException::class);
    $fails(fn()=>$save(1,3,[1],1),DomainException::class);
    $pdo->exec('INSERT INTO tenant_user_roles VALUES(2,1,1)');
    $save(1,2,[2],2);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_user_roles WHERE user_id=2')->fetchColumn()===1,'Membership update destroyed separately configured roles');
    $session=[];repairAssert((int)$workspace->state(2,$session)['current']['id']===2,'Removed membership still selected');
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=2');
    $session=[];repairAssert($workspace->state(2,$session)['current']===null,'Primary bypassed tenant release');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=2');
    $pdo->exec("INSERT INTO roles VALUES(99,'sysadmin','Sysadmin')");$pdo->exec('INSERT INTO user_roles VALUES(4,99)');
    $save(4,4,[],2);
    $session=[];repairAssert((int)$workspace->state(4,$session)['current']['id']===2,'Sysadmin primary requires artificial membership');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=4')->fetchColumn()===0,'Sysadmin membership created automatically');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    $session=[];repairAssert($workspace->state(4,$session)['current']===null,'Primary tenant retained sysadmin permission after revocation');
    $before=$service->snapshot(2);
    $pdo->exec("CREATE TRIGGER reject_assignment_audit BEFORE INSERT ON tenant_user_assignment_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    $fails(fn()=>$save(1,2,[1,2],1),PDOException::class);
    repairAssert($service->snapshot(2)===$before,'Audit failure did not roll back allowed/primary tenants');
    $pdo->exec('DROP TRIGGER reject_assignment_audit');
    require __DIR__.'/support/lead_microsoft_binding_cases.php';
    require __DIR__.'/support/user_tenant_editor_cases.php';
    require __DIR__.'/support/lead_mailbox_provision_cases.php';
    echo "User tenant assignment: allowed tenants, primary selection at every login, live revocation, roles preserved, sysadmin without membership, stale saves and atomic audit passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
