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
$database = 'weconnect_tender_list_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20))");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'Visible person','active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel'];$g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(1,$g,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders',1),($g,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'reader','Reader'),(2,$g,'reader','Reader')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1),(1,$g,2)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders',2),($g,2,'tenders',2)");
    $pdo->exec("CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(100),main_customer_number VARCHAR(40))");
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared company','123'),(2,'Other company','456')");
    $pdo->exec("CREATE TABLE tenders(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT,customer_id INT,title VARCHAR(255),status_code VARCHAR(40),created_at DATETIME,submission_deadline DATETIME,owner_user_id INT,portal_password_encrypted TEXT)");
    for($i=0;$i<111;$i++) $pdo->exec("INSERT INTO tenders(tenant_id,customer_id,title,status_code,created_at) VALUES($w,1,'Pagination baseline','draft','2026-01-01')");
    $pdo->exec("CREATE TABLE tender_statuses(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),is_active TINYINT,sort_order INT)");
    $pdo->exec("INSERT INTO tender_statuses VALUES(1,'draft','Entwurf',1,1),(2,'won','Gewonnen',1,2)");
    $pdo->exec("CREATE TABLE tender_documents(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tender_id BIGINT UNSIGNED,document_group VARCHAR(30),original_name VARCHAR(255),size_bytes BIGINT,created_at DATETIME)");
    $pdo->exec("CREATE TABLE tender_price_requests(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tender_id BIGINT UNSIGNED,status_code VARCHAR(40))");
    $blocked=static function(callable $call,string $why):void {try{$call();}catch(DomainException|InvalidArgumentException){return;}throw new RuntimeException($why);};
    require __DIR__.'/support/tenant_tender_list_cases.php';
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
