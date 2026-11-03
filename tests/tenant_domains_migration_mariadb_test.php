<?php
declare(strict_types=1);
// Migration 478 on the isolated synthetic local MariaDB only.
function domainMigrationAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
domainMigrationAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
domainMigrationAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
domainMigrationAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_domain_migration_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32),name VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel Logistics GmbH'),(2,'globalmind','GlobalMind'),(3,'wecombi','WeCombi')");
    $sql = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/478_tenant_domains.sql');
    foreach ([1,2] as $_) $pdo->exec($sql);
    $rows = $pdo->query('SELECT domain,tenant_id,is_exclusive,requires_workspace,login_branding FROM tenant_domains ORDER BY domain')->fetchAll();
    domainMigrationAssert($rows === [
        ['domain'=>'weconnect.global-mind.at','tenant_id'=>2,'is_exclusive'=>1,'requires_workspace'=>1,'login_branding'=>0],
        ['domain'=>'wemail.global-mind.at','tenant_id'=>2,'is_exclusive'=>1,'requires_workspace'=>0,'login_branding'=>1],
        ['domain'=>'wemail.wenzel-logistics.com','tenant_id'=>1,'is_exclusive'=>1,'requires_workspace'=>0,'login_branding'=>0],
    ], 'Migrated assignments must equal the previous code constants: '.json_encode($rows));
    $rejects = [
        "INSERT INTO tenant_domains(domain,tenant_id,is_exclusive) VALUES('weconnect.global-mind.at',3,1)" => 'Exclusive domain must belong to one tenant',
        "INSERT INTO tenant_domains(domain,tenant_id,is_exclusive,requires_workspace) VALUES('shared.example.test',3,0,1)" => 'Lock flag requires exclusive domain',
        "INSERT INTO tenant_domains(domain,tenant_id,is_exclusive,login_branding) VALUES('shared.example.test',3,0,1)" => 'Branding flag requires exclusive domain',
        "INSERT INTO tenant_domains(domain,tenant_id) VALUES('x.example.test',99)" => 'Unknown tenant must be rejected',
    ];
    foreach ($rejects as $statement => $message) {
        try { $pdo->exec($statement); throw new LogicException($message); } catch (PDOException) {}
    }
    $pdo->exec("INSERT INTO tenant_domains(domain,tenant_id) VALUES('shared.example.test',2),('shared.example.test',3)");
    domainMigrationAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_domains WHERE domain='shared.example.test'")->fetchColumn() === 2, 'Shared domain must allow several tenants');
    echo "PASS: migration 478 repeatable, takeover equals previous constants, exclusive uniqueness, flag and tenant constraints, shared domains.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
