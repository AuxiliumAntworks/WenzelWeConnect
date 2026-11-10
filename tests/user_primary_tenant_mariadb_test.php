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
    // Decision 09.11.2026: exactly one tenant per user plus the role in that tenant.
    $assign=static function(int $actor,int $user,int $tenant,?int $role,?string $expected=null,?string $roleExpected=null) use($pdo,$service):void {
        $expected??=$service::version($service->snapshot($user));
        $roleExpected??=$service::version($service->roleState($user));
        $pdo->beginTransaction();
        try {$service->assign($actor,$user,$expected,$tenant,$role,$roleExpected);$pdo->commit();}
        catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    };
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);};
    $active=static fn(int $user):array=>array_map('intval',$pdo->query("SELECT tenant_id FROM user_tenant_memberships WHERE user_id=$user AND status='active' ORDER BY tenant_id")->fetchAll(PDO::FETCH_COLUMN));
    $fails(fn()=>$assign(2,2,1,1),DomainException::class);
    $fails(fn()=>$assign(3,2,1,1),DomainException::class);
    $assign(1,2,2,3);
    $page=$service->page(1,2);
    repairAssert($active(2)===[2] && $page['tenant']===2 && $page['role']===3 && $page['primary']===2 && $page['others']===[],'Single tenant and role not saved: '.json_encode($page));
    repairAssert($pdo->query('SELECT GROUP_CONCAT(CONCAT(tenant_id,":",role_id)) FROM tenant_user_roles WHERE user_id=2')->fetchColumn()==='2:3','Tenant role not saved');
    $workspace=new App\Tenancy\TenantWorkspace($pdo);
    $session=[];$state=$workspace->state(2,$session);
    repairAssert((int)$state['current']['id']===2,'Tenant not used on login');
    // Switching the tenant disables the former membership; its stored role stays without effect.
    $assign(1,2,1,2);
    repairAssert($active(2)===[1] && $service->page(1,2)['role']===2,'Tenant switch not saved');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_user_roles WHERE user_id=2')->fetchColumn()===2,'Stored role of the former tenant removed');
    $session=[];$state=$workspace->state(2,$session);
    repairAssert((int)$state['current']['id']===1 && count($state['available'])===1,'Former tenant still available');
    $stale=$service::version($service->snapshot(2));$staleRoles=$service::version($service->roleState(2));
    $assign(1,2,1,1);
    $fails(fn()=>$assign(1,2,1,2,$stale),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$assign(1,2,1,2,null,$staleRoles),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$assign(1,2,1,3),DomainException::class); // role of another tenant
    $fails(fn()=>$assign(1,2,1,0),DomainException::class); // role missing
    $fails(fn()=>$assign(1,2,0,1),DomainException::class);
    $fails(fn()=>$assign(1,2,999,1),DomainException::class);
    $fails(fn()=>$assign(1,3,1,1),DomainException::class); // locked user, new active membership
    // Forms opened before the change: one tenant, role unchanged.
    $assign(1,2,1,null);
    repairAssert($service->page(1,2)['role']===1 && $active(2)===[1],'Old form changed the role');
    // Existing double memberships are shown and reduced to the chosen tenant on save.
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=2");
    $page=$service->page(1,2);
    repairAssert($page['tenant']===1 && count($page['others'])===1,'Double membership not reported: '.json_encode($page['others']));
    $assign(1,2,1,1);
    repairAssert($active(2)===[1],'Double membership not reduced');
    // Membership page: a second active tenant is refused; role changes of the existing membership stay possible.
    $membership=new App\Tenancy\TenantMembershipAdministration($pdo);
    $state2=$membership->load(1,2,2)['state'];
    $fails(fn()=>$membership->save(1,2,2,App\Tenancy\TenantMembershipAdministration::version($state2),'active',[3]),DomainException::class);
    $state1=$membership->load(1,1,2)['state'];
    $membership->save(1,1,2,App\Tenancy\TenantMembershipAdministration::version($state1),'active',[2]);
    repairAssert($service->page(1,2)['role']===2,'Role change on the membership page refused');
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=1');
    $session=[];repairAssert($workspace->state(2,$session)['current']===null,'Tenant bypassed access release');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=1');
    // Sysadmin: login default only, no automatic membership or role (global sysadmin rule).
    $pdo->exec("INSERT INTO roles VALUES(99,'sysadmin','Sysadmin')");$pdo->exec('INSERT INTO user_roles VALUES(4,99)');
    $assign(4,4,2,0);
    $session=[];repairAssert((int)$workspace->state(4,$session)['current']['id']===2,'Sysadmin default tenant not used');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=4')->fetchColumn()===0,'Sysadmin membership created automatically');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_user_roles WHERE user_id=4')->fetchColumn()===0,'Sysadmin role created automatically');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    $session=[];repairAssert($workspace->state(4,$session)['current']===null,'Default tenant retained sysadmin permission after revocation');
    $before=$service->snapshot(2);$rolesBefore=$service->roleState(2);
    $pdo->exec("CREATE TRIGGER reject_assignment_audit BEFORE INSERT ON tenant_user_assignment_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    $fails(fn()=>$assign(1,2,2,3),PDOException::class);
    repairAssert($service->snapshot(2)===$before && $service->roleState(2)===$rolesBefore,'Audit failure did not roll back tenant and role');
    $pdo->exec('DROP TRIGGER reject_assignment_audit');
    require __DIR__.'/support/lead_microsoft_binding_cases.php';
    require __DIR__.'/support/user_tenant_editor_cases.php';
    require __DIR__.'/support/lead_mailbox_provision_cases.php';
    require __DIR__.'/support/user_microsoft_login_editor_cases.php';
    echo "User tenant assignment: one tenant with its role, tenant switch, double memberships, membership page, old forms, sysadmin without membership, stale saves and atomic audit passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
