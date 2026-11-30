<?php
declare(strict_types=1);
// ZM-2c (Nutzerentscheidung 30.11.2026): Grundwerte (scope 0) pflegt ausschließlich der Sysadmin. A design permission row
// for scope 0 with can_write no longer allows saving it (design parameters and tenant design profiles); reading and tenant
// scopes are unchanged. Isolated synthetic local MariaDB only.
require dirname(__DIR__).'/app/bootstrap.php';
use App\Tenancy\{TenantDesignParameters,TenantDesignService};

function dbAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
dbAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$db = 'weconnect_design_base_'.bin2hex(random_bytes(5)); $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`');
    foreach ([
        "CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))",
        "CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))",
        "CREATE TABLE user_roles(user_id INT,role_id INT)",
        "CREATE TABLE app_tenants(id INT PRIMARY KEY,name VARCHAR(80))",
        "CREATE TABLE tenant_design_permissions(user_id INT,scope_id INT,can_write TINYINT,PRIMARY KEY(user_id,scope_id))",
        "CREATE TABLE tenant_design_profiles(scope_id INT PRIMARY KEY,tenant_id INT NULL,values_json LONGTEXT)",
    ] as $sql) $pdo->exec($sql);
    // 7 = sysadmin, 8 = design editor with write rights for scope 0 and tenant 2.
    $pdo->exec("INSERT INTO users VALUES(7,'active'),(8,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(7,1),(8,2)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'Wenzel'),(2,'Global Mind')");
    $pdo->exec('INSERT INTO tenant_design_permissions VALUES(8,0,1),(8,2,1)');
    $pdo->exec("INSERT INTO tenant_design_profiles VALUES(0,NULL,'{}'),(2,2,'{}')");
    foreach ([new TenantDesignParameters($pdo), new TenantDesignService($pdo)] as $service) {
        $name = $service::class;
        $denied = false; try { $service->authorize(8, 0, true); } catch (DomainException) { $denied = true; }
        dbAssert($denied, $name.': non-sysadmin must not save the base value');
        $service->authorize(8, 0, false);
        $service->authorize(8, 2, true);
        $service->authorize(7, 0, true);
        $contexts = []; foreach ($service->contexts(8) as $c) $contexts[(int)$c['scope_id']] = (int)$c['can_write'];
        dbAssert(($contexts[0] ?? null) === 0 && ($contexts[2] ?? null) === 1, $name.': base listed read-only for non-sysadmin: '.json_encode($contexts));
        $sys = []; foreach ($service->contexts(7) as $c) $sys[(int)$c['scope_id']] = (int)$c['can_write'];
        dbAssert(($sys[0] ?? null) === 1, $name.': sysadmin keeps write access to the base value');
    }
    echo "tenant_design_base_sysadmin_only_mariadb_test: OK\n";
} finally { $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`'); }
