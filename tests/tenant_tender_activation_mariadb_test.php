<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Auth/SysadminAccess.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAdministrationAuthority.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantRegistry.php';
require_once dirname(__DIR__).'/app/Tenancy/PermissionConflict.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantMembershipAdministration.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardInstaller.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderUserRoleAssignment.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderActivation.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantTenderActivation;
use App\Tenancy\TenantTenderPermissionCatalog;
use App\Tenancy\TenantTenderRoleStandardInstaller;
use App\Tenancy\TenantTenderUserRoleAssignment;

function tenderActivationAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function tenderActivationRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) return;
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) tenderActivationRemoveDirectory($item->getPathname()); else unlink($item->getPathname());
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderActivationAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderActivationAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tenderActivationAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not isolated');

$database = 'weconnect_tender_activation_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-activation-evidence-'.bin2hex(random_bytes(6));
tenderActivationAssert(mkdir($evidenceParent, 0700), 'Could not create evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active','System','system'),(2,'active','Inside','inside')");
    $pdo->exec('CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales_internal','Innendienst')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2)');
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-membership-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $pdo->exec("ALTER TABLE app_tenants ADD revision INT UNSIGNED NOT NULL DEFAULT 0, ADD entry_domain VARCHAR(253) NULL");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wenzel-logistics.com' WHERE code='wenzel'");
    $pdo->exec('CREATE TABLE tenant_registry_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,actor_id INT UNSIGNED NOT NULL,before_values JSON NULL,after_values JSON NOT NULL,occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)) ENGINE=InnoDB');
    $wenzel = (int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL UNIQUE) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,$wenzel)");
    $pdo->exec('CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL,title VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenders VALUES(1,$wenzel,'One'),(2,$wenzel,'Two')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $insertScope = $pdo->prepare('INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)');
    foreach (array_keys(TenantTenderPermissionCatalog::LABELS) as $scope) $insertScope->execute([$wenzel,$scope]);
    (new TenantTenderRoleStandardInstaller($pdo,$evidenceParent))->apply(1);
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(1,$wenzel,'active',0),(2,$wenzel,'active',0)");
    (new TenantTenderUserRoleAssignment($pdo,$evidenceParent))->apply(1);

    $activation = new TenantTenderActivation($pdo,$evidenceParent);
    $preview = $activation->inspect();
    tenderActivationAssert($preview['can_apply'] && $preview['state'] === 'inactive', 'Initial activation preview mismatch');
    tenderActivationAssert(!$preview['workspace']['present'] && $preview['workspace']['ready'] === 0, 'Missing initial workspace row was not recognized safely');
    try { $activation->apply(2); throw new RuntimeException('Non-sysadmin activated tenant'); } catch (DomainException) {}
    $result = $activation->apply(1);
    tenderActivationAssert($result['changed'] && count($result['enabled_scopes']) === 9, 'Expected partial activation was not applied');
    tenderActivationAssert((int)$pdo->query("SELECT access_enabled FROM app_tenants WHERE id=$wenzel")->fetchColumn() === 1, 'Tenant not enabled');
    tenderActivationAssert((int)$pdo->query("SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=$wenzel")->fetchColumn() === 1, 'Workspace not released');
    tenderActivationAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=$wenzel AND is_enabled=1")->fetchColumn() === 9, 'Wrong enabled scope count');
    tenderActivationAssert((int)$pdo->query("SELECT COALESCE(SUM(is_enabled),0) FROM tenant_permission_scopes WHERE tenant_id=$wenzel AND scope_code IN ('tenders.delivery','tenders.delivery.reconcile')")->fetchColumn() === 0, 'Mail scopes were enabled');
    tenderActivationAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_registry_audit WHERE tenant_id=$wenzel")->fetchColumn() === 1, 'Activation audit missing');
    foreach (['preview.json','transaction-before.json','transaction-after.json','post-check.json','result.json','rollback.sql','manifest.sha256'] as $file) tenderActivationAssert(is_file($result['evidence_directory'].'/'.$file), 'Missing evidence: '.$file);
    tenderActivationAssert(str_contains((string)file_get_contents($result['evidence_directory'].'/rollback.sql'), '@wc_tender_rollback_ok=1'), 'Rollback is not revision guarded');

    $repeat = $activation->apply(1);
    tenderActivationAssert(!$repeat['changed'] && $repeat['after']['state'] === 'active_without_mail', 'Repeat was not idempotent');
    tenderActivationAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_registry_audit WHERE tenant_id=$wenzel")->fetchColumn() === 1, 'Repeat created audit row');
    $pdo->exec("INSERT INTO tenant_roles(tenant_id,code,name) VALUES($wenzel,'rogue','Rogue')");
    $rogue = (int)$pdo->query("SELECT id FROM tenant_roles WHERE tenant_id=$wenzel AND code='rogue'")->fetchColumn();
    $pdo->exec("INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES($wenzel,$rogue,'tenders',3)");
    $unexpectedPermission = $activation->inspect();
    tenderActivationAssert(!$unexpectedPermission['can_apply'] && count($unexpectedPermission['permissions']['problems']) === 1, 'Unexpected tender role permission was accepted');
    $pdo->exec("DELETE FROM tenant_role_permissions WHERE tenant_id=$wenzel AND role_id=$rogue");
    $pdo->exec("DELETE FROM tenant_roles WHERE tenant_id=$wenzel AND id=$rogue");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$wenzel AND scope_code='tenders.archive'");
    $conflict = $activation->inspect();
    tenderActivationAssert(!$conflict['can_apply'] && $conflict['state'] === 'conflict', 'Partial activation drift was accepted');

    echo "Tenant tender activation: guarded partial release, audit, mail block, idempotency and drift stop passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderActivationRemoveDirectory($evidenceParent);
}
