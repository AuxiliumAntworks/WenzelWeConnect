<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Migration 568): change_logs gets a tenant reference; CompactChangeLog writes the working tenant (NULL without
// context); the logging page restricts non-sysadmins to their working tenant. Isolated synthetic local MariaDB only.
require dirname(__DIR__).'/app/bootstrap.php';
function clAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
clAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$database = 'weconnect_change_logs_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $schema = getenv('CHANGE_LOGS_SCHEMA');
    $pdo->exec($schema !== false && is_file($schema) ? (string)file_get_contents($schema)
        : "CREATE TABLE change_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),table_name VARCHAR(100) NULL,record_id VARCHAR(100) NULL,changed_fields LONGTEXT NULL,created_at DATETIME NULL)");
    $context = static function (?int $tenant): void {
        $class = new ReflectionClass(App\Tenancy\TenantRequestContext::class);
        $class->setStaticPropertyValue('memo', $tenant === null ? null : ['tenant'=>$tenant,'name'=>'T','legacy_owner'=>$tenant===1,'areas'=>[]]);
        $class->setStaticPropertyValue('resolved', true);
    };
    // Before the migration: writes keep working without the column.
    $context(2);
    App\Core\CompactChangeLog::write($pdo, 'offer', '1', 5, 'offer.saved', [], ['title']);
    $migration = dirname(__DIR__).'/_database/migrations/568_change_logs_tenant.sql';
    foreach ([1, 2] as $_) foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents($migration)) as $sql) $pdo->exec($sql);
    App\Core\DatabaseSchema::forget($pdo);
    $index = $pdo->query("SHOW INDEX FROM change_logs WHERE Key_name='idx_change_logs_tenant_id'")->fetchAll();
    clAssert(App\Core\DatabaseSchema::hasColumn($pdo, 'change_logs', 'tenant_id') && array_column($index, 'Column_name') === ['tenant_id', 'id'], 'Migration 568 column and index (repeatable)');
    clAssert($pdo->query('SELECT tenant_id FROM change_logs WHERE entity_id="1"')->fetchColumn() === null, 'Existing rows stay without tenant');
    App\Core\CompactChangeLog::write($pdo, 'offer', '2', 5, 'offer.saved', [], ['title']);
    $context(null);
    App\Core\CompactChangeLog::write($pdo, 'offer', '3', null, 'offer.saved', [], ['title']);
    $rows = $pdo->query('SELECT entity_id,tenant_id FROM change_logs ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    clAssert($rows === ['1'=>null, '2'=>2, '3'=>null], 'Writer stores the working tenant, NULL without context: '.json_encode($rows));
    $plan = $pdo->query("EXPLAIN SELECT id FROM change_logs cl WHERE cl.tenant_id=2 ORDER BY id DESC LIMIT 26")->fetch();
    clAssert(($plan['key'] ?? '') === 'idx_change_logs_tenant_id', 'Filtered list uses the tenant index: '.json_encode($plan));
    $controller = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/SystemAdministrationController.php');
    clAssert(str_contains($controller, "if (!\\App\\Auth\\SysadminAccess::allows(\$pdo, (int)\\current_user_id())) {") && str_contains($controller, "'cl.tenant_id = :log_tenant'") && str_contains($controller, 'FROM change_logs cl\'.($logTenantWhere'), 'Logging page restricts list and facets for non-sysadmins');
    echo "change_logs_tenant_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
