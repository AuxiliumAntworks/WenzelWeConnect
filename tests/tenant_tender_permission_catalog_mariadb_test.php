<?php
declare(strict_types=1);

// Disposable synthetic schema only; no application bootstrap or environment credentials.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalogInstaller.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAdministrationAuthority.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantPermissionPage.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantPermissionPage;
use App\Tenancy\TenantTenderPermissionCatalog;
use App\Tenancy\TenantTenderPermissionCatalogInstaller;

function tenderCatalogAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function tenderCatalogRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) {
            tenderCatalogRemoveDirectory($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderCatalogAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderCatalogAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$server = $pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
tenderCatalogAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
tenderCatalogAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');

$database = 'weconnect_tender_catalog_test_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-catalog-evidence-'.bin2hex(random_bytes(6));
tenderCatalogAssert(mkdir($evidenceParent, 0700), 'Could not create isolated evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active','Sysadmin','sys')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(1,1)");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) {
            $pdo->exec($sql);
        }
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $wenzel = (int)$tenants['wenzel'];
    $globalMind = (int)$tenants['globalmind'];
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL UNIQUE) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,$wenzel)");
    $pdo->exec('CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL,title VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenders VALUES(1,$wenzel,'One'),(2,$wenzel,'Two')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($wenzel,0)");

    $installer = new TenantTenderPermissionCatalogInstaller($pdo, $evidenceParent);
    $preview = $installer->inspect();
    tenderCatalogAssert($preview['can_apply'] === true && count($preview['catalog']['missing']) === 11, 'Fresh catalogue preview mismatch');
    tenderCatalogAssert($preview['permissions']['total'] === 0 && $preview['activation']['ready_workspaces'] === 0, 'Preview changed activation state');

    $result = $installer->apply();
    tenderCatalogAssert($result['catalog_entries_created'] === 11 && $result['catalog_entries_total'] === 11, 'Catalogue entries were not created exactly once');
    tenderCatalogAssert($result['scopes_enabled'] === 0 && $result['role_permissions_created'] === 0 && $result['user_overrides_created'] === 0, 'Catalogue install granted access');
    $rows = $pdo->query("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=$wenzel ORDER BY scope_code")->fetchAll(PDO::FETCH_KEY_PAIR);
    tenderCatalogAssert(array_keys($rows) === array_values(array_unique(array_keys($rows))), 'Duplicate catalogue scopes found');
    tenderCatalogAssert(count($rows) === count(TenantTenderPermissionCatalog::LABELS), 'Catalogue scope count mismatch');
    tenderCatalogAssert(array_diff_key(TenantTenderPermissionCatalog::LABELS, $rows) === [] && array_sum(array_map('intval', $rows)) === 0, 'Catalogue is incomplete or enabled');
    tenderCatalogAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_role_permissions')->fetchColumn() === 0, 'Role permissions were inferred');
    tenderCatalogAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_user_permission_overrides')->fetchColumn() === 0, 'User overrides were inferred');
    tenderCatalogAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_permission_administrators')->fetchColumn() === 0, 'Administrator grants were inferred');
    tenderCatalogAssert((int)$pdo->query("SELECT COUNT(*) FROM tenders WHERE tenant_id<>$wenzel OR tenant_id IS NULL")->fetchColumn() === 0, 'Tender ownership changed');

    $contexts = (new TenantPermissionPage($pdo))->contexts(1);
    $tenderContexts = array_values(array_filter($contexts, static fn(array $context): bool => (int)$context['tenant_id'] === $wenzel && str_starts_with($context['scope_code'], 'tenders')));
    tenderCatalogAssert(count($tenderContexts) === 11, 'Sysadmin cannot configure the prepared catalogue');
    tenderCatalogAssert(array_sum(array_map(static fn(array $context): int => (int)$context['is_enabled'], $tenderContexts)) === 0, 'Prepared contexts appear enabled');

    foreach (['preview.json','transaction-before.json','transaction-after.json','post-check.json','rollback-permission-catalog.sql','result.json','manifest.sha256'] as $file) {
        tenderCatalogAssert(is_file($result['evidence_directory'].'/'.$file), 'Missing catalogue evidence: '.$file);
    }
    foreach (file($result['evidence_directory'].'/manifest.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        tenderCatalogAssert(preg_match('/^([a-f0-9]{64})  ([^\/]+)$/D', $line, $parts) === 1, 'Invalid catalogue manifest line');
        tenderCatalogAssert(hash_file('sha256', $result['evidence_directory'].'/'.$parts[2]) === $parts[1], 'Catalogue evidence checksum mismatch');
    }

    $repeat = $installer->apply();
    tenderCatalogAssert($repeat['catalog_entries_created'] === 0 && $repeat['after']['catalog']['complete'] === true, 'Catalogue install is not idempotent');

    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$wenzel AND scope_code='tenders'");
    tenderCatalogAssert($installer->inspect()['can_apply'] === false, 'Enabled scope did not stop catalogue installer');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$wenzel AND scope_code='tenders'");
    $pdo->exec("UPDATE tenders SET tenant_id=$globalMind WHERE id=2");
    tenderCatalogAssert($installer->inspect()['can_apply'] === false, 'Foreign tender assignment did not stop catalogue installer');

    echo "Tenant tender permission catalogue: disabled registration, UI visibility, no grants, evidence, idempotency and conflict stops passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderCatalogRemoveDirectory($evidenceParent);
}
