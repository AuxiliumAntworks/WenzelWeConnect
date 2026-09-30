<?php
declare(strict_types=1);

// Disposable synthetic schema only; no application bootstrap or environment credentials.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRolloutCheck.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderSchemaInstaller.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantTenderRolloutCheck;
use App\Tenancy\TenantTenderSchemaInstaller;

function tenderRolloutAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function tenderSchemaSignature(PDO $pdo, string $table): string
{
    $stmt = $pdo->prepare("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,IFNULL(COLUMN_DEFAULT,'<NULL>') COLUMN_DEFAULT,EXTRA,IFNULL(CHARACTER_SET_NAME,'') CHARACTER_SET_NAME,IFNULL(COLLATION_NAME,'') COLLATION_NAME,IFNULL(GENERATION_EXPRESSION,'') GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
    $stmt->execute([$table]);
    $columns = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT NON_UNIQUE,INDEX_TYPE,GROUP_CONCAT(CONCAT(IFNULL(COLUMN_NAME,''),':',IFNULL(SUB_PART,''),':',IFNULL(COLLATION,'')) ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE,INDEX_TYPE ORDER BY NON_UNIQUE,INDEX_TYPE,columns_spec");
    $stmt->execute([$table]);
    $indexes = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT k.REFERENCED_TABLE_NAME,GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') local_columns,GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') referenced_columns,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL GROUP BY k.CONSTRAINT_NAME,k.REFERENCED_TABLE_NAME,r.UPDATE_RULE,r.DELETE_RULE ORDER BY k.REFERENCED_TABLE_NAME,local_columns,referenced_columns");
    $stmt->execute([$table]);
    $foreignKeys = $stmt->fetchAll();
    return hash('sha256', json_encode([$columns, $indexes, $foreignKeys], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

function tenderRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) {
            tenderRemoveDirectory($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$package = $root.'/_database/staged/tenant-tender-workflow';
$sources = json_decode((string)file_get_contents($package.'/sources.json'), true, 512, JSON_THROW_ON_ERROR);
tenderRolloutAssert(hash_file('sha256', $package.'/'.$sources['package']['file']) === $sources['package']['sha256'], 'Package checksum mismatch');
foreach ($sources['sources'] as $file => $hash) {
    tenderRolloutAssert(hash_file('sha256', $root.'/'.$file) === $hash, 'Source changed; review staged schema: '.$file);
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderRolloutAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderRolloutAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$server = $pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
tenderRolloutAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
tenderRolloutAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');

$database = 'weconnect_tender_rollout_test_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-rollout-evidence-'.bin2hex(random_bytes(6));
tenderRolloutAssert(mkdir($evidenceParent, 0700), 'Could not create isolated evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO users VALUES(1),(2)');
    foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/tenant-foundation.sql')) as $sql) {
        $pdo->exec($sql);
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w = (int)$tenants['wenzel'];
    $g = (int)$tenants['globalmind'];
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared company'),(2,'Other company')");
    $pdo->exec('CREATE TABLE tenders(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,title VARCHAR(255) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenders(customer_id,title) VALUES(1,'Existing one'),(2,'Existing two')");
    $pdo->exec('CREATE TABLE tender_documents(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tender_price_requests(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tender_price_request_messages(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED NOT NULL,scope_code VARCHAR(100) NOT NULL,is_enabled TINYINT NOT NULL,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'offers',1)");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,0)");

    $beforeMigration = (new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    tenderRolloutAssert($beforeMigration['schema_compatible'] === false, 'Unmigrated tender schema was accepted');
    tenderRolloutAssert($beforeMigration['activation']['tenders_total'] === 2, 'Unmigrated tender count was not reported');
    tenderRolloutAssert($beforeMigration['activation']['tenders_assigned'] === null && $beforeMigration['activation']['tenders_unassigned'] === null, 'Missing tenant_id column was queried');
    tenderRolloutAssert($beforeMigration['dependencies']['compatible'] === true, 'Compatible dependency schema was rejected');
    tenderRolloutAssert($beforeMigration['shared_customer_coverage']['mapped'] === 2 && $beforeMigration['shared_customer_coverage']['orphaned'] === 0, 'Shared customer coverage mismatch');

    (new MigrationRunner($pdo, $package))->ensureTable();

    $beforeTenders = $pdo->query('SELECT id,customer_id,title FROM tenders ORDER BY id')->fetchAll();
    $beforeScopes = $pdo->query('SELECT * FROM tenant_permission_scopes ORDER BY tenant_id,scope_code')->fetchAll();
    $checker = new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json');
    $installer = new TenantTenderSchemaInstaller($pdo, $checker, $package, $evidenceParent);
    $preview = $installer->inspect();
    tenderRolloutAssert($preview['can_apply'] === true, 'Guarded installer rejected compatible starting state: '.json_encode($preview['preconditions'], JSON_THROW_ON_ERROR));
    tenderRolloutAssert($preview['preconditions']['migration_ledger_compatible'] === true, 'Migration ledger was rejected');
    $installation = $installer->apply();
    tenderRolloutAssert($installation['tender_data_preserved'] === true, 'Installer did not attest tender data preservation');
    tenderRolloutAssert($installation['statements_executed'] > 0, 'Installer executed no statements');
    tenderRolloutAssert(is_dir($installation['evidence_directory']), 'Installer evidence directory missing');
    foreach (['before-check.json', 'after-check.json', 'definitions-before.sql', 'tenders-before.json', 'tenders-before.sql', 'result.json', 'manifest.sha256'] as $file) {
        tenderRolloutAssert(is_file($installation['evidence_directory'].'/'.$file), 'Missing installer evidence: '.$file);
    }
    $manifest = file($installation['evidence_directory'].'/manifest.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    tenderRolloutAssert(is_array($manifest) && $manifest !== [], 'Evidence manifest is empty');
    foreach ($manifest as $line) {
        tenderRolloutAssert(preg_match('/^([a-f0-9]{64})  ([^\/]+)$/D', $line, $parts) === 1, 'Invalid evidence manifest line');
        tenderRolloutAssert(hash_file('sha256', $installation['evidence_directory'].'/'.$parts[2]) === $parts[1], 'Evidence checksum mismatch: '.$parts[2]);
    }
    tenderRolloutAssert($installer->inspect()['can_apply'] === false, 'Successful tender migration could be applied again');
    tenderRolloutAssert($pdo->query('SELECT id,customer_id,title FROM tenders ORDER BY id')->fetchAll() === $beforeTenders, 'Existing tender values changed');
    tenderRolloutAssert((int)$pdo->query('SELECT COUNT(*) FROM tenders WHERE tenant_id IS NOT NULL')->fetchColumn() === 0, 'Existing tenders were adopted implicitly');
    tenderRolloutAssert($pdo->query('SELECT * FROM tenant_permission_scopes ORDER BY tenant_id,scope_code')->fetchAll() === $beforeScopes, 'Tender rights were enabled implicitly');

    $tables = [
        'tenant_tender_write_audit',
        'tenant_tender_document_writes',
        'tenant_tender_document_removals',
        'tenant_tender_document_versions',
        'tenant_tender_request_writes',
        'tenant_tender_request_changes',
        'tenant_tender_reply_documents',
        'tenant_tender_approvals',
        'tenant_tender_approval_decisions',
        'tenant_tender_submissions',
        'tenant_tender_results',
        'tenant_tender_submission_withdrawals',
        'tenant_tender_result_withdrawals',
        'tenant_tender_archives',
        'tenant_tender_deliveries',
        'tenant_tender_public_links',
        'tenant_tender_public_link_accesses',
    ];
    foreach ($tables as $table) {
        tenderRolloutAssert((int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn() === 0, 'Historical workflow data adopted: '.$table);
    }

    $pdo->exec("UPDATE tenders SET tenant_id=$w WHERE id=1");
    $pdo->exec("UPDATE tenders SET tenant_id=$g WHERE id=2");
    $rejected = static function(string $sql) use ($pdo): void {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            tenderRolloutAssert((int)($e->errorInfo[1] ?? 0) === 1452, 'Unexpected constraint failure: '.$e->getMessage());
            return;
        }
        throw new RuntimeException('Expected constraint rejection: '.$sql);
    };
    $rejected('UPDATE tenders SET tenant_id=99999 WHERE id=2');
    $rejected('UPDATE tenders SET customer_id=99999 WHERE id=2');
    $rejected("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,new_data) VALUES($g,1,2,'0123456789abcdef0123456789abcdef','update','{}')");

    $actual = [];
    foreach ($tables as $table) {
        $actual[$table] = tenderSchemaSignature($pdo, $table);
    }
    if (in_array('--print-signatures', $argv, true)) {
        echo json_encode(['algorithm' => 'sha256 of ordered information_schema columns, indexes and foreign keys; generated constraint and index names ignored', 'tables' => $actual], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    }
    $expected = json_decode((string)file_get_contents($package.'/schema-signatures.json'), true, 512, JSON_THROW_ON_ERROR)['tables'];
    tenderRolloutAssert($actual === $expected, 'Tender schema signatures changed');
    $rollout = (new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    tenderRolloutAssert($rollout['schema_compatible'] === true, 'Read-only tender rollout checker rejected tested schema');
    tenderRolloutAssert($rollout['activation']['tenders_assigned'] === 2 && $rollout['activation']['approval_rounds'] === 0, 'Rollout population evidence mismatch');
    $pdo->exec('ALTER TABLE tenant_tender_deliveries ADD unexpected_column INT NULL');
    $drift = (new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    tenderRolloutAssert($drift['schema_compatible'] === false && $drift['nonmatching_tables'] === ['tenant_tender_deliveries'], 'Tender schema drift was accepted');
    echo "Tender rollout package: preservation, shared-customer binding, disabled rights, tenant constraints, signatures and drift detection passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderRemoveDirectory($evidenceParent);
}
