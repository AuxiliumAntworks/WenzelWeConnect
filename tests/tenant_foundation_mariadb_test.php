<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


use App\Database\MigrationRunner;
use App\Tenancy\TenantAccess;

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
$database = 'weconnect_tenant_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked'),(4,'invited'),(5,'disabled')");
    $before=$pdo->query('SELECT * FROM users ORDER BY id')->fetchAll();
    foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-foundation.sql')) as $sql) { $pdo->exec($sql); }
    repairAssert($before===$pdo->query('SELECT * FROM users ORDER BY id')->fetchAll(),'Existing users changed');
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $gate=new TenantAccess($pdo);
    $denied=static function(int $user,int $tenant) use ($gate): void {
        try { $gate->requireForUser($user,$tenant); } catch (DomainException) { return; }
        throw new RuntimeException('Unauthorized tenant accepted');
    };
    repairAssert(count($tenants)===3 && $gate->availableForUser(1)===[], 'Initial registry must be closed');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(3,$w,'active'),(4,$w,'active'),(5,$w,'active')");
    $denied(1,$w);
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
    repairAssert($gate->requireForUser(1,$w)['code']==='wenzel','Explicit Wenzel membership missing');
    repairAssert(count($gate->availableForUser(1))===1,'Disabled foreign tenant exposed');
    foreach ([[1,$g],[2,$w],[3,$w],[4,$w],[5,$w],[0,$w],[1,0],[1,-1],[1,999999]] as [$u,$t]) { $denied($u,$t); }
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $denied(1,$w);
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $denied(1,$w);
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE app_tenants SET access_enabled=0 WHERE id=$w");
    $denied(1,$w);
    foreach (["INSERT INTO user_tenant_memberships (user_id,tenant_id) VALUES (999999,$w)","INSERT INTO user_tenant_memberships (user_id,tenant_id) VALUES (1,999999)","INSERT INTO user_tenant_memberships (user_id,tenant_id) VALUES (1,$w)","DELETE FROM app_tenants WHERE id=$w","DELETE FROM users WHERE id=1"] as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) { repairAssert(in_array($e->errorInfo[1],[1451,1452,1062],true),'Unexpected constraint error'); continue; }
        throw new RuntimeException('Constraint failed');
    }
    echo "PASS: registry defaults, unchanged users, explicit membership, disabled tenants/users, absent membership, revocations, invalid IDs, unique keys, foreign keys and deletion protection\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
