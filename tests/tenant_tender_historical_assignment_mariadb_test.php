<?php
declare(strict_types=1);

// Disposable synthetic schema only; no application bootstrap or environment credentials.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRolloutCheck.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderHistoricalAssignment.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantTenderHistoricalAssignment;
use App\Tenancy\TenantTenderRolloutCheck;

function tenderAssignmentAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function tenderAssignmentRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) {
            tenderAssignmentRemoveDirectory($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$package = $root.'/_database/staged/tenant-tender-workflow';
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderAssignmentAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderAssignmentAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$server = $pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
tenderAssignmentAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
tenderAssignmentAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');

$database = 'weconnect_tender_assignment_test_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-assignment-evidence-'.bin2hex(random_bytes(6));
tenderAssignmentAssert(mkdir($evidenceParent, 0700), 'Could not create isolated evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO users VALUES(1),(2)');
    foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/tenant-foundation.sql')) as $sql) {
        $pdo->exec($sql);
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $wenzel = (int)$tenants['wenzel'];
    $globalMind = (int)$tenants['globalmind'];
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL UNIQUE,FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,$wenzel)");
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared one'),(2,'Shared two')");
    $pdo->exec('CREATE TABLE tenders(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,title VARCHAR(255) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenders(customer_id,title) VALUES(1,'Legacy one'),(2,'Legacy two')");
    $pdo->exec('CREATE TABLE tender_documents(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tender_price_requests(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tender_price_request_messages(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED NOT NULL,scope_code VARCHAR(100) NOT NULL,is_enabled TINYINT NOT NULL,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($wenzel,'offers',1)");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($wenzel,0)");
    foreach (MigrationRunner::splitStatements((string)file_get_contents($package.'/tender_workflow_01_schema.sql')) as $sql) {
        $pdo->exec($sql);
    }

    $checker = new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json');
    $assignment = new TenantTenderHistoricalAssignment($pdo, $checker, $evidenceParent);
    $preview = $assignment->inspect();
    tenderAssignmentAssert($preview['can_apply'] === true, 'Compatible legacy inventory was rejected');
    tenderAssignmentAssert($preview['counts']['total'] === 2 && $preview['counts']['unassigned'] === 2, 'Preview inventory mismatch');
    tenderAssignmentAssert($preview['safety']['workflow_rows'] === 0 && $preview['safety']['enabled_tender_scopes'] === 0, 'Preview activation state mismatch');
    $beforeRows = $pdo->query('SELECT id,customer_id,title FROM tenders ORDER BY id')->fetchAll();
    $beforeScopes = $pdo->query('SELECT * FROM tenant_permission_scopes ORDER BY tenant_id,scope_code')->fetchAll();

    $result = $assignment->apply();
    tenderAssignmentAssert($result['assigned'] === 2, 'Not all legacy tenders were assigned');
    tenderAssignmentAssert($result['non_tenant_data_preserved'] === true, 'Non-tenant preservation was not attested');
    tenderAssignmentAssert($result['after']['counts']['owned_by_target'] === 2 && $result['after']['counts']['unassigned'] === 0, 'Post-assignment inventory mismatch');
    tenderAssignmentAssert($result['after']['safety']['ready_workspaces'] === 0 && $result['after']['safety']['enabled_tender_scopes'] === 0 && $result['after']['safety']['workflow_rows'] === 0, 'Assignment activated tender operations');
    tenderAssignmentAssert($pdo->query('SELECT id,customer_id,title FROM tenders ORDER BY id')->fetchAll() === $beforeRows, 'Assignment changed business data');
    tenderAssignmentAssert($pdo->query('SELECT * FROM tenant_permission_scopes ORDER BY tenant_id,scope_code')->fetchAll() === $beforeScopes, 'Assignment changed permission scopes');
    foreach (['preview.json', 'transaction-before.json', 'transaction-after.json', 'post-check.json', 'tenders-before.json', 'tenant-assignments-before.sql', 'rollback-assigned-tenders.sql', 'result.json', 'manifest.sha256'] as $file) {
        tenderAssignmentAssert(is_file($result['evidence_directory'].'/'.$file), 'Missing assignment evidence: '.$file);
    }
    $manifest = file($result['evidence_directory'].'/manifest.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    tenderAssignmentAssert(is_array($manifest) && $manifest !== [], 'Assignment evidence manifest is empty');
    foreach ($manifest as $line) {
        tenderAssignmentAssert(preg_match('/^([a-f0-9]{64})  ([^\/]+)$/D', $line, $parts) === 1, 'Invalid assignment manifest line');
        tenderAssignmentAssert(hash_file('sha256', $result['evidence_directory'].'/'.$parts[2]) === $parts[1], 'Assignment evidence checksum mismatch: '.$parts[2]);
    }
    $repeat = $assignment->apply();
    tenderAssignmentAssert($repeat['assigned'] === 0 && $repeat['after']['counts']['owned_by_target'] === 2, 'Assignment is not idempotent');

    $pdo->exec("UPDATE tenders SET tenant_id=$globalMind WHERE id=2");
    $conflict = $assignment->inspect();
    tenderAssignmentAssert($conflict['can_apply'] === false && $conflict['counts']['owned_by_other'] === 1, 'Foreign tenant assignment was accepted');
    try {
        $assignment->apply();
        throw new RuntimeException('Foreign tenant assignment did not block apply');
    } catch (DomainException) {
    }
    $pdo->exec("UPDATE tenders SET tenant_id=$wenzel WHERE id=2");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($wenzel,'tenders.view',1)");
    tenderAssignmentAssert($assignment->inspect()['can_apply'] === false, 'Enabled tender scope was accepted');

    echo "Tenant tender historical assignment: guarded preview, preservation, evidence, idempotency and conflict stops passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderAssignmentRemoveDirectory($evidenceParent);
}
