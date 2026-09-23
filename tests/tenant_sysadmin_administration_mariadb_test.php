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
$database = 'weconnect_sysadmin_test_'.bin2hex(random_bytes(6));
$directory = $runtime.'/sysadmin-migrations-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'active','Sysadmin','sys'),(2,'active','User','user'),(3,'locked','Locked','locked'),(4,'active','Legacy','legacy'),(5,'active','Superadmin','super')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'legacy','Sysadmin'),(3,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(1,1),(3,1),(4,2),(5,3)");
    foreach(['340_tenant_administration.sql','343_tenant_sysadmin_administration.sql'] as $file)copy(dirname(__DIR__).'/_database/migrations/'.$file,$directory.'/'.$file);
    $runner=new MigrationRunner($pdo,$directory);repairAssert(count($runner->migrate())===2,'Migrations failed');repairAssert($runner->migrate()===[],'Repeat failed');
    $registry=new App\Tenancy\TenantRegistry($pdo);
    $page=new App\Tenancy\TenantPermissionPage($pdo);
    $authority=new App\Tenancy\TenantAdministrationAuthority($pdo);
    $fails=static function(callable $fn,string $type=DomainException::class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $type,'Unexpected '.$e::class);return;}throw new RuntimeException('Expected rejection');};
    repairAssert(count($page->contexts(1))===3&&count($page->contexts(4))===3,'Sysadmin needs no delegation or release');
    foreach([2,3,5] as $actor){repairAssert($page->contexts($actor)===[],'Non-Sysadmin/locked user has contexts');$fails(fn()=>$registry->load($actor));}
    $id=$registry->save(1,0,0,'newtenant','New tenant');
    repairAssert(count($page->contexts(1))===4,'New tenant unavailable');
    $members=new App\Tenancy\TenantMembershipAdministration($pdo);
    $panel=$members->load(1,$id,2);$members->save(1,$id,2,$members::version($panel['state']),'active',[]);
    $pdo->exec("INSERT INTO tenant_roles(tenant_id,code,name) VALUES($id,'sales_external','Sales')");$role=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO tenant_role_offer_scopes(tenant_id,role_id,scope_mode) VALUES($id,$role,'own')");
    $permissions=new App\Tenancy\TenantPermissionAdministration($pdo);
    $permissions->setRoleDefault(1,$id,'offers',$role,AccessLevel::from(3),null);
    $permissions->setUserOverride(1,$id,'offers',2,AccessLevel::from(2),null);
    $actions=new App\Tenancy\OfferActionAdministration($pdo);
    $panel=$actions->load(1,$id,'role',$role);$decisions=array_fill_keys(array_keys(App\Tenancy\OfferActionCatalog::LABELS),'allow');
    $actions->save(1,$id,'role',$role,$panel['version'],$decisions);
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=1")->fetchColumn()===0,'Sysadmin was silently made a member');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_action_permission_audit')->fetchColumn()===1,'Nonmember actor audit missing');
    // Own membership and roles are editable by the highest administrator.
    $panel=$members->load(1,$id,1);$members->save(1,$id,1,$members::version($panel['state']),'active',[$role]);
    $permissions->setUserOverride(1,$id,'offers',1,AccessLevel::from(3),null);
    $permissions->setRoleDefault(1,$id,'offers',$role,AccessLevel::from(2),AccessLevel::from(3));
    repairAssert(!$page->load(1,$id,'offers')['roles'][0]['own_role'],'Own role editor disabled');
    $scope=new App\Tenancy\OfferScopeSettings($pdo);$panel=$scope->load(1,$id);$scope->save(1,$id,(int)$panel['role']['revision'],'all_write');
    $drafts=new App\Tenancy\OfferRoleDraftService($pdo);$panel=$drafts->load(1,$id,$role);$drafts->save(1,$id,$role,$panel['revision'],$decisions);
    $panel=$actions->load(1,$id,'user',1);repairAssert(!$panel['target']['own'],'Self editor disabled');$actions->save(1,$id,'user',1,$panel['version'],$decisions);
    $fails(fn()=>$actions->save(1,$id,'user',1,$panel['version'],$decisions),App\Tenancy\PermissionConflict::class);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM app_tenants WHERE access_enabled=1')->fetchColumn()===0,'Administration released tenants');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_permission_scopes WHERE is_enabled=1')->fetchColumn()===0,'Administration released scopes');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_action_policies WHERE is_enabled=1')->fetchColumn()===0,'Administration released policies');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    repairAssert($page->contexts(1)===[],'Revoked role retained contexts');
    $fails(fn()=>$permissions->setRoleDefault(1,$id,'offers',$role,AccessLevel::from(3),AccessLevel::from(2)));
    $fails(fn()=>$registry->load(1));
    $fails(fn()=>$actions->save(1,$id,'user',2,'invalid',$decisions));
    $fails(fn()=>$scope->save(1,$id,2,'own'));
    $fails(fn()=>$drafts->save(1,$id,$role,1,$decisions));
    echo "Sysadmin administration: all tenants without delegation/membership/release, self-management, audit, conflicts, role revocation and inactive/non-Sysadmin denial passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    foreach(glob($directory.'/*.sql') as $file)unlink($file);
    rmdir($directory);
}
