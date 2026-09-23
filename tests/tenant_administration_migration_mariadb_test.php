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
$database = 'weconnect_admin_release_test_'.bin2hex(random_bytes(6));
$directory = $runtime.'/admin-release-migrations-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL,name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES (1,'active','Admin','admin'),(2,'active','User','user'),(3,'locked','Locked','locked')");
    copy(dirname(__DIR__).'/_database/migrations/340_tenant_administration.sql',$directory.'/340_tenant_administration.sql');
    $runner=new MigrationRunner($pdo,$directory);
    repairAssert(count($runner->migrate())===1,'Production migration runs');
    repairAssert($runner->migrate()===[],'Second run is a no-op');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM app_tenants WHERE access_enabled<>0')->fetchColumn()===0,'No tenant automatically enabled');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_registry_administrators')->fetchColumn()===0,'No automatic administrators');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships')->fetchColumn()===0,'No automatic membership');
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB");
    $registry=new App\Tenancy\TenantRegistry($pdo);
    try { $registry->load(1); throw new RuntimeException('Missing grant accepted'); } catch (DomainException) {}
    $pdo->exec("INSERT INTO users VALUES(4,'active','Legacy sysadmin','legacy'),(5,'active','Existing grant','existing'),(6,'disabled','Disabled sysadmin','disabled')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'superadmin','Superadmin'),(3,'legacy','Sysadmin'),(4,'admin','Admin')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(1,3),(2,2),(2,4),(3,1),(4,3),(6,1)');
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(5)');
    copy(dirname(__DIR__).'/_database/migrations/341_tenant_registry_sysadmins.sql',$directory.'/341_tenant_registry_sysadmins.sql');
    repairAssert(count($runner->migrate())===1,'Sysadmin grant migration runs after 340');
    repairAssert($runner->migrate()===[],'Repeated grant migration is a no-op');
    $granted=array_map('intval',$pdo->query('SELECT user_id FROM tenant_registry_administrators ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN));
    repairAssert($granted===[1,4,5],'Only active Sysadmins added; existing grants preserved');
    foreach(MigrationRunner::splitStatements(file_get_contents($directory.'/341_tenant_registry_sysadmins.sql')) as $sql) $pdo->exec($sql);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_registry_administrators')->fetchColumn()===3,'SQL is idempotent');
    foreach([2,3,6] as $denied) {
        try { $registry->load($denied); throw new RuntimeException('Non-Sysadmin or inactive account granted'); } catch (DomainException) {}
    }
    $registry->load(1);$registry->load(4);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships')->fetchColumn()===0,'Sysadmin grant adds no memberships');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM app_tenants WHERE access_enabled<>0')->fetchColumn()===0,'Sysadmin grant activates no tenants');
    copy(dirname(__DIR__).'/_database/migrations/342_shared_tenant_entry_domains.sql',$directory.'/342_shared_tenant_entry_domains.sql');
    repairAssert(count($runner->migrate())===1,'Shared domain migration runs');
    repairAssert($runner->migrate()===[],'Shared domain migration repeat is a no-op');
    $shared=$registry->save(1,0,0,'shared','Shared','weconnect.wenzel-logistics.com');
    repairAssert($registry->load(1,$shared)['target']['entry_domain']==='weconnect.wenzel-logistics.com','Shared domain saved');
    $id=$registry->save(1,0,0,'testtenant','Test tenant','test.example');
    repairAssert($registry->load(1,$id)['target']['entry_domain']==='test.example','Registry save/read');
    $members=new App\Tenancy\TenantMembershipAdministration($pdo);
    $panel=$members->load(1,$id,2);
    $members->save(1,$id,2,$members::version($panel['state']),'active',[]);
    repairAssert($members->load(1,$id,2)['state']['status']==='active','Membership save/read');
    // Explicit test-only delegation: never installed by the migration.
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$id");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$id,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($id,'offers',1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES(1,$id,'offers',3)");
    $pdo->exec("INSERT INTO tenant_roles(tenant_id,code,name) VALUES($id,'sales_external','Sales')");
    $role=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO tenant_role_offer_scopes(tenant_id,role_id,scope_mode) VALUES($id,$role,'own')");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES($id,'offers',1)");
    $page=new App\Tenancy\TenantPermissionPage($pdo);
    repairAssert(count($page->load(1,$id,'offers')['users'])===2,'Permission page loads');
    $permissions=new App\Tenancy\TenantPermissionAdministration($pdo);
    $permissions->setRoleDefault(1,$id,'offers',$role,AccessLevel::from(2),null);
    $scope=new App\Tenancy\OfferScopeSettings($pdo);
    $scope->save(1,$id,$scope->load(1,$id)['role']['revision'],'all_read');
    $actions=new App\Tenancy\OfferActionAdministration($pdo);
    $panel=$actions->load(1,$id,'role',$role);
    $decisions=array_fill_keys(array_keys(App\Tenancy\OfferActionCatalog::LABELS),'deny');
    $actions->save(1,$id,'role',$role,$panel['version'],$decisions);
    $actions->load(1,$id,'user',2);
    $drafts=new App\Tenancy\OfferRoleDraftService($pdo);
    $panel=$drafts->load(1,$id,$role);
    $drafts->save(1,$id,$role,$panel['revision'],$decisions);
    foreach (['tenant_registry_audit','tenant_membership_audit','tenant_permission_audit','tenant_offer_scope_audit','tenant_action_permission_audit','tenant_role_action_draft_audit'] as $table) {
        repairAssert((int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn()>0,'Audit missing: '.$table);
    }
    $pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
    $registry->load(1); // Live Sysadmin authority survives removal of the legacy grant.
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    try { $registry->load(1); throw new RuntimeException('Revoked grant accepted'); } catch (DomainException) {}
    echo "Production administration migration: fresh install, repeat, registry, memberships, permissions, scopes, actions, drafts and audit passed.\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$database.'`');
    unlink($directory.'/340_tenant_administration.sql');
    if(is_file($directory.'/341_tenant_registry_sysadmins.sql')) unlink($directory.'/341_tenant_registry_sysadmins.sql');
    if(is_file($directory.'/342_shared_tenant_entry_domains.sql')) unlink($directory.'/342_shared_tenant_entry_domains.sql');
    rmdir($directory);
}
