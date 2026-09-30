<?php
declare(strict_types=1);

// Disposable synthetic schema only; no application bootstrap or environment credentials.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardInstaller.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantTenderPermissionCatalog;
use App\Tenancy\TenantTenderRoleStandardCatalog;
use App\Tenancy\TenantTenderRoleStandardInstaller;

function tenderRoleAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function tenderRoleRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) {
            tenderRoleRemoveDirectory($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderRoleAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderRoleAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server = $pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
tenderRoleAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
tenderRoleAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');

$database = 'weconnect_tender_roles_test_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-role-evidence-'.bin2hex(random_bytes(6));
tenderRoleAssert(mkdir($evidenceParent, 0700), 'Could not create isolated evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active','Sysadmin','sys'),(2,'active','User','user')");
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
    $insertScope = $pdo->prepare('INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)');
    foreach (array_keys(TenantTenderPermissionCatalog::LABELS) as $scope) {
        $insertScope->execute([$wenzel, $scope]);
    }

    tenderRoleAssert(TenantTenderRoleStandardCatalog::validate(), 'Role standard catalogue is invalid');
    $installer = new TenantTenderRoleStandardInstaller($pdo, $evidenceParent);
    $preview = $installer->inspect();
    tenderRoleAssert($preview['can_apply'] === true && count($preview['roles']['missing']) === 5, 'Fresh role preview mismatch');
    tenderRoleAssert(count($preview['permissions']['missing']) === 55 && $preview['catalog']['enabled'] === [], 'Fresh permission preview mismatch');
    try {
        $installer->apply(2);
        throw new RuntimeException('Non-sysadmin role preparation succeeded');
    } catch (DomainException) {
    }

    $result = $installer->apply(1);
    tenderRoleAssert($result['roles_created'] === 5 && $result['role_permissions_created'] === 55, 'Role standards were not created exactly once');
    tenderRoleAssert($result['scopes_enabled'] === 0 && $result['user_assignments_created'] === 0, 'Role preparation activated access');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_roles WHERE tenant_id=$wenzel")->fetchColumn() === 5, 'Unexpected role count');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_permissions WHERE tenant_id=$wenzel")->fetchColumn() === 55, 'Unexpected permission count');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_audit WHERE tenant_id=$wenzel")->fetchColumn() === 55, 'Role defaults were not audited');
    tenderRoleAssert((int)$pdo->query("SELECT COALESCE(SUM(is_enabled),0) FROM tenant_permission_scopes WHERE tenant_id=$wenzel AND scope_code LIKE 'tenders%'")->fetchColumn() === 0, 'Tender scope was enabled');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_user_roles WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'User role was inferred');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_user_permission_overrides WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'User override was inferred');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_administrators WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'Administrator grant was inferred');
    $levels = $pdo->query("SELECT r.code,p.scope_code,p.access_level FROM tenant_role_permissions p JOIN tenant_roles r ON r.tenant_id=p.tenant_id AND r.id=p.role_id WHERE p.tenant_id=$wenzel")->fetchAll();
    $actual = [];
    foreach ($levels as $row) {
        $actual[$row['code']][$row['scope_code']] = (int)$row['access_level'];
    }
    tenderRoleAssert($actual == TenantTenderRoleStandardCatalog::LEVELS, 'Stored role matrix differs from catalogue');

    foreach (['preview.json','transaction-before.json','transaction-after.json','post-check.json','rollback-tender-role-standards.sql','result.json','manifest.sha256'] as $file) {
        tenderRoleAssert(is_file($result['evidence_directory'].'/'.$file), 'Missing role evidence: '.$file);
    }
    $rollback = (string)file_get_contents($result['evidence_directory'].'/rollback-tender-role-standards.sql');
    tenderRoleAssert(str_contains($rollback, 's.is_enabled=0') && !str_contains($rollback, ' SET '), 'Rollback is not limited to disabled standards');
    foreach (file($result['evidence_directory'].'/manifest.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        tenderRoleAssert(preg_match('/^([a-f0-9]{64})  ([^\/]+)$/D', $line, $parts) === 1, 'Invalid role manifest line');
        tenderRoleAssert(hash_file('sha256', $result['evidence_directory'].'/'.$parts[2]) === $parts[1], 'Role evidence checksum mismatch');
    }

    foreach (MigrationRunner::splitStatements($rollback) as $sql) {
        $pdo->exec($sql);
    }
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_permissions WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'Rollback kept newly prepared permissions');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_roles WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'Rollback kept newly prepared roles');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=$wenzel")->fetchColumn() === 11, 'Rollback removed permission catalogue');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_audit WHERE tenant_id=$wenzel")->fetchColumn() === 55, 'Rollback erased audit history');
    $reprepared = $installer->apply(1);
    tenderRoleAssert($reprepared['roles_created'] === 5 && $reprepared['role_permissions_created'] === 55, 'Role standards could not be prepared after guarded rollback');

    $repeat = $installer->apply(1);
    tenderRoleAssert($repeat['roles_created'] === 0 && $repeat['role_permissions_created'] === 0, 'Role preparation is not idempotent');
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_audit WHERE tenant_id=$wenzel")->fetchColumn() === 110, 'Idempotent run created audit events');

    $adminRole = (int)$pdo->query("SELECT id FROM tenant_roles WHERE tenant_id=$wenzel AND code='admin'")->fetchColumn();
    $pdo->exec("DELETE FROM tenant_role_permissions WHERE tenant_id=$wenzel AND role_id=$adminRole AND scope_code='tenders.public_link'");
    $pdo->exec("CREATE TRIGGER reject_role_audit BEFORE INSERT ON tenant_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try {
        $installer->apply(1);
        throw new RuntimeException('Audit failure was ignored');
    } catch (PDOException $exception) {
        tenderRoleAssert($exception->getCode() === '45000', 'Unexpected audit failure');
    }
    tenderRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_permissions WHERE tenant_id=$wenzel AND role_id=$adminRole AND scope_code='tenders.public_link'")->fetchColumn() === 0, 'Audit failure did not roll back permission');
    $pdo->exec('DROP TRIGGER reject_role_audit');
    tenderRoleAssert($installer->apply(1)['role_permissions_created'] === 1, 'Missing role permission was not restored');

    $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$wenzel AND role_id=$adminRole AND scope_code='tenders'");
    tenderRoleAssert($installer->inspect()['can_apply'] === false, 'Conflicting role permission did not stop installer');
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$wenzel AND role_id=$adminRole AND scope_code='tenders'");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$wenzel AND scope_code='tenders'");
    tenderRoleAssert($installer->inspect()['can_apply'] === false, 'Enabled tender scope did not stop installer');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$wenzel AND scope_code='tenders'");
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(2,$wenzel,'active',NOW()); INSERT INTO tenant_user_roles VALUES(2,$wenzel,$adminRole)");
    tenderRoleAssert($installer->inspect()['can_apply'] === false, 'Existing user assignment did not stop installer');
    $pdo->exec("DELETE FROM tenant_user_roles WHERE tenant_id=$wenzel; DELETE FROM user_tenant_memberships WHERE tenant_id=$wenzel");
    $pdo->exec("UPDATE tenders SET tenant_id=$globalMind WHERE id=2");
    tenderRoleAssert($installer->inspect()['can_apply'] === false, 'Foreign tender assignment did not stop installer');

    echo "Tenant tender role standards: five roles, 55 inactive defaults, audit, evidence, idempotency and conflict stops passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderRoleRemoveDirectory($evidenceParent);
}
