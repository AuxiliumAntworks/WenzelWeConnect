<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','TenantPermissionAdministration','PermissionConflict'] as $class) {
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

$database='weconnect_admin_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES (1,$w,'active',NOW()),(2,$w,'active',NOW()),(3,$w,'active',NOW()),(1,$g,'active',NOW()),(2,$g,'active',NOW())");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES ($w,'offers',1),($w,'tenders',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Reader'),(2,$g,'foreign','Foreign'),(3,$w,'own','Own')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (2,$w,1),(1,$w,3)");
    $service=new App\Tenancy\TenantPermissionAdministration($pdo);
    $count=static fn()=>(int)$pdo->query('SELECT COUNT(*) FROM tenant_permission_audit')->fetchColumn();
    $deny=static function(callable $call) use($count): void {
        $before=$count();
        try { $call(); } catch (DomainException) { repairAssert($count()===$before,'Denied write audited as success'); return; }
        throw new RuntimeException('Unauthorized change succeeded');
    };
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',2,AccessLevel::Read,null));
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (1,$w,'offers',3)");
    repairAssert($service->setRoleDefault(1,$w,'offers',1,AccessLevel::Read,null),'Role default not saved');
    repairAssert($service->setUserOverride(1,$w,'offers',2,AccessLevel::None,null),'Override not saved');
    $resolver=new TenantPermissionResolver($pdo);
    repairAssert($resolver->resolve(2,$w,'offers')->effective===AccessLevel::None,'Override ineffective');
    repairAssert($service->setUserOverride(1,$w,'offers',2,null,AccessLevel::None),'Restore failed');
    repairAssert($resolver->resolve(2,$w,'offers')->effective===AccessLevel::Read,'Role not restored');
    $audit=$pdo->query('SELECT * FROM tenant_permission_audit ORDER BY id')->fetchAll();
    repairAssert(count($audit)===3 && (int)$audit[1]['actor_id']===1 && (int)$audit[1]['subject_id']===2 && $audit[1]['scope_code']==='offers','Audit identity/context missing');
    repairAssert($audit[1]['before_level']===null && (int)$audit[1]['after_level']===0 && $audit[2]['after_level']===null && $audit[2]['occurred_at']!==null,'Audit null/zero/time incorrect');
    repairAssert(!$service->setUserOverride(1,$w,'offers',2,null,null) && $count()===3,'No-op created event');
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',1,AccessLevel::Write,null));
    $deny(fn()=>$service->setRoleDefault(1,$w,'offers',3,AccessLevel::Write,null));
    $deny(fn()=>$service->setRoleDefault(1,$w,'offers',2,AccessLevel::Write,null));
    $deny(fn()=>$service->setUserOverride(1,$g,'offers',2,AccessLevel::Write,null));
    $deny(fn()=>$service->setUserOverride(1,$w,'tenders',2,AccessLevel::Write,null));
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',9999,AccessLevel::Write,null));
    $service->setUserOverride(1,$w,'offers',2,AccessLevel::Info,null);
    try { $service->setUserOverride(1,$w,'offers',2,AccessLevel::Write,null); throw new LogicException('Stale update accepted'); }
    catch (RuntimeException $e) { repairAssert(str_contains($e->getMessage(),'zwischenzeitlich'),'Wrong conflict exception'); }
    repairAssert($resolver->resolve(2,$w,'offers')->effective===AccessLevel::Info,'Stale write changed data');
    $pdo->exec('UPDATE tenant_permission_administrators SET max_access_level=1');
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',2,AccessLevel::Write,AccessLevel::Info));
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',2,null,AccessLevel::Info));
    $deny(fn()=>$service->setRoleDefault(1,$w,'offers',1,AccessLevel::None,AccessLevel::Read));
    $pdo->exec('UPDATE tenant_permission_administrators SET max_access_level=3');
    foreach ([
        ["UPDATE users SET status='locked' WHERE id=1", "UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w", "UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w", "UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'", "UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'"]
    ] as [$off,$on]) {
        $pdo->exec($off); $deny(fn()=>$service->setUserOverride(1,$w,'offers',2,AccessLevel::Write,AccessLevel::Info)); $pdo->exec($on);
    }
    // Audit storage failure must roll back the preceding permission write.
    $before=$count();
    $pdo->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON tenant_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try { $service->setUserOverride(1,$w,'offers',2,AccessLevel::Write,AccessLevel::Info); throw new LogicException('Audit failure ignored'); }
    catch (PDOException $e) { repairAssert($e->getCode()==='45000','Unexpected audit failure'); }
    repairAssert(!$pdo->inTransaction() && $count()===$before && $resolver->resolve(2,$w,'offers')->effective===AccessLevel::Info,'Permission/audit not atomic');
    $pdo->exec('DROP TRIGGER reject_audit');
    $service->setRoleDefault(1,$w,'offers',1,null,AccessLevel::Read);
    $pdo->exec('DELETE FROM tenant_permission_administrators');
    $deny(fn()=>$service->setUserOverride(1,$w,'offers',2,AccessLevel::Write,AccessLevel::Info));
    echo "PASS: delegated tenant/scope/ceiling, self-change denial, role ownership, restore, stale update conflict, audit before/after, no-op, live revocations and rollback on audit failure\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
