<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver'] as $class) {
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
$database = 'weconnect_permissions_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(2,$w,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) VALUES ($w,'offers',1),($g,'offers',1),($w,'tenders.documents',1),($w,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Leser'),(2,$w,'writer','Bearbeiter'),(3,$g,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,1,'offers',2),($w,2,'offers',3),($g,3,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,1),(1,$w,2),(1,$g,3)");
    $resolver=new TenantPermissionResolver($pdo);
    $level=static fn(int $u,int $t,string $scope='offers')=>$resolver->resolve($u,$t,$scope)->effective;
    repairAssert($level(1,$w)===AccessLevel::Write,'Highest role must win');
    repairAssert(count($resolver->resolve(1,$w,'offers')->roleSources)===2,'Role origins missing');
    repairAssert($level(1,$g)===AccessLevel::Info,'Roles leaked between companies');
    repairAssert($level(2,$w)===AccessLevel::None,'Membership alone grants no permission');
    repairAssert($level(3,$w)===AccessLevel::None,'User without membership accepted');
    repairAssert($level(1,$w,'missing')===AccessLevel::None,'Unknown scope accepted');
    repairAssert($level(1,$w,'tenders')===AccessLevel::None,'Scope permission leaked');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES (1,$w,'offers',0)");
    $d=$resolver->resolve(1,$w,'offers');
    repairAssert($d->override===AccessLevel::None && $d->effective===AccessLevel::None && $d->roleDefault===AccessLevel::Write,'Explicit no-access must replace roles');
    // Full role/override matrix, including no-override versus explicit zero.
    $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=2");
    foreach ([0,1,2,3] as $roleLevel) {
        $pdo->exec("UPDATE tenant_role_permissions SET access_level=$roleLevel WHERE tenant_id=$w AND role_id=1");
        foreach ([null,0,1,2,3] as $override) {
            $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='offers'");
            if ($override!==null) { $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES (1,$w,'offers',$override)"); }
            $decision=$resolver->resolve(1,$w,'offers');
            $expected=$override ?? $roleLevel;
            repairAssert($decision->effective->value===$expected,'Role/override precedence failed');
            foreach (AccessLevel::cases() as $required) {
                repairAssert($decision->allows($required)===($required!==AccessLevel::None && $expected >= $required->value),'Level implications failed');
            }
        }
    }
    $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w");
    repairAssert($level(1,$w)===AccessLevel::Write,'Restore default failed');
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=1 WHERE tenant_id=$w AND role_id=1");
    repairAssert($level(1,$w)===AccessLevel::Info,'Updated role default not observed');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES (1,$w,'offers',2),(2,$w,'offers',3),(1,$w,'tenders.documents',2)");
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1");
    repairAssert($level(1,$w)===AccessLevel::Read,'Role change overrode individual exception');
    repairAssert($level(2,$w)===AccessLevel::Write,'Explicit grant without role missing');
    repairAssert($level(1,$w,'tenders.documents')===AccessLevel::Read && $level(1,$w,'tenders')===AccessLevel::None,'Scope hierarchy was inferred');
    foreach ([
        ["UPDATE users SET status='locked' WHERE id=1", "UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE users SET status='invited' WHERE id=1", "UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE users SET status='disabled' WHERE id=1", "UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w", "UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w", "UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'", "UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'"]
    ] as [$disable,$restore]) {
        $pdo->exec($disable);
        repairAssert(!$resolver->resolve(1,$w,'offers')->allows(AccessLevel::Info),'Gate bypassed by override');
        $pdo->exec($restore);
        repairAssert($level(1,$w)===AccessLevel::Read,'Restored gate not observed');
    }
    $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='offers'");
    $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w");
    repairAssert($level(1,$w)===AccessLevel::None,'Revoked role cached');
    foreach ([[0,$w],[1,0],[-1,$w],[1,999999]] as [$u,$t]) { repairAssert($level($u,$t)===AccessLevel::None,'Invalid identity accepted'); }
    foreach (['','Offers','offers%','offers*',"offers' OR 1=1 --",str_repeat('a',101)] as $scope) {
        try { $resolver->resolve(1,$w,$scope); } catch (InvalidArgumentException) { continue; }
        throw new RuntimeException('Invalid scope accepted');
    }
    foreach ([
        "INSERT INTO tenant_user_roles VALUES (1,$w,3)",
        "INSERT INTO tenant_user_roles VALUES (3,$w,1)",
        "INSERT INTO tenant_role_permissions VALUES ($g,1,'offers',3)",
        "INSERT INTO tenant_user_permission_overrides VALUES (3,$w,'offers',3)",
        "INSERT INTO tenant_user_permission_overrides VALUES (1,$g,'missing',3)",
        "UPDATE tenant_user_permission_overrides SET access_level=4 WHERE user_id=2",
        "UPDATE tenant_role_permissions SET access_level=4 WHERE role_id=1",
        "DELETE FROM user_tenant_memberships WHERE user_id=2 AND tenant_id=$w"
    ] as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) { repairAssert(in_array($e->errorInfo[1],[1451,1452,4025],true),'Unexpected constraint failure'); continue; }
        throw new RuntimeException('Cross-tenant/orphan/level constraint failed');
    }
    echo "PASS: role/override matrix, inheritance, origins, cross-tenant and scope isolation, live revocations, disabled gates, malformed scopes and database constraints\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
