<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAdministrationAuthority.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantRegistry.php';
require_once dirname(__DIR__).'/app/Tenancy/PermissionConflict.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantMembershipAdministration.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardCatalog.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderRoleStandardInstaller.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantTenderUserRoleAssignment.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantTenderPermissionCatalog;
use App\Tenancy\TenantTenderRoleStandardInstaller;
use App\Tenancy\TenantTenderUserRoleAssignment;

function tenderUserRoleAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function tenderUserRoleRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) return;
    foreach (new FilesystemIterator($directory) as $item) {
        if ($item->isDir() && !$item->isLink()) tenderUserRoleRemoveDirectory($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tenderUserRoleAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
tenderUserRoleAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server = $pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only')->fetch();
tenderUserRoleAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');

$database = 'weconnect_tender_user_roles_'.bin2hex(random_bytes(6));
$evidenceParent = $runtime.'/tender-user-role-evidence-'.bin2hex(random_bytes(6));
tenderUserRoleAssert(mkdir($evidenceParent, 0700), 'Could not create evidence directory');
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES
        (1,'active','System','system'),(2,'active','Super','super'),(3,'active','Inside','inside'),
        (4,'active','Outside','outside'),(5,'active','Dispatch','dispatch'),(6,'active','Read','read')");
    $pdo->exec('CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO roles VALUES
        (1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'),(3,'sales_internal','Innendienst'),
        (4,'sales_external','Kundenbetreuer'),(5,'disponent','Disponent'),(6,'viewer','Viewer')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(3,5),(4,4),(5,5),(6,6)');
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-membership-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $wenzel = (int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL UNIQUE) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,$wenzel)");
    $pdo->exec('CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL,title VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenders VALUES(1,$wenzel,'One')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($wenzel,0)");
    $insertScope = $pdo->prepare('INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)');
    foreach (array_keys(TenantTenderPermissionCatalog::LABELS) as $scope) $insertScope->execute([$wenzel,$scope]);
    (new TenantTenderRoleStandardInstaller($pdo,$evidenceParent))->apply(1);
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES
        (1,$wenzel,'active',0),(2,$wenzel,'active',0),(3,$wenzel,'active',0),
        (4,$wenzel,'active',0),(5,$wenzel,'active',0),(6,$wenzel,'active',0)");

    $assignment = new TenantTenderUserRoleAssignment($pdo,$evidenceParent);
    $preview = $assignment->inspect();
    tenderUserRoleAssert($preview['can_apply'] && count($preview['pending']) === 6 && $preview['problems'] === [], 'Initial assignment preview mismatch');
    tenderUserRoleAssert($preview['role_distribution'] === ['admin'=>2,'sales_internal'=>1,'sales_external'=>1,'viewer'=>1,'disponent'=>1], 'Role precedence mismatch');
    try {
        $assignment->apply(3);
        throw new RuntimeException('Non-sysadmin applied assignments');
    } catch (DomainException) {
    }
    $result = $assignment->apply(1);
    tenderUserRoleAssert($result['assignments_created'] === 6 && $result['assignments_total'] === 6, 'Assignments were not created exactly once');
    tenderUserRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_user_roles WHERE tenant_id=$wenzel")->fetchColumn() === 6, 'Unexpected tenant role count');
    tenderUserRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_membership_audit WHERE tenant_id=$wenzel")->fetchColumn() === 6, 'Assignments were not audited');
    tenderUserRoleAssert((int)$pdo->query("SELECT SUM(revision) FROM user_tenant_memberships WHERE tenant_id=$wenzel")->fetchColumn() === 6, 'Membership revisions were not advanced');
    tenderUserRoleAssert((int)$pdo->query("SELECT COALESCE(SUM(is_enabled),0) FROM tenant_permission_scopes WHERE tenant_id=$wenzel AND scope_code LIKE 'tenders%'")->fetchColumn() === 0, 'Assignment enabled scopes');
    tenderUserRoleAssert((int)$pdo->query("SELECT access_enabled FROM app_tenants WHERE id=$wenzel")->fetchColumn() === 0, 'Assignment enabled tenant access');
    tenderUserRoleAssert((int)$pdo->query("SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=$wenzel")->fetchColumn() === 0, 'Assignment released workspace');
    foreach (['preview.json','created.json','post-check.json','result.json','manifest.sha256'] as $file) {
        tenderUserRoleAssert(is_file($result['evidence_directory'].'/'.$file), 'Missing evidence: '.$file);
    }
    $repeat = $assignment->apply(1);
    tenderUserRoleAssert($repeat['assignments_created'] === 0, 'Idempotent repeat created assignments');
    tenderUserRoleAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_membership_audit WHERE tenant_id=$wenzel")->fetchColumn() === 6, 'Idempotent repeat created audit rows');

    $pdo->exec("INSERT INTO users VALUES(7,'active','Unmapped','unmapped')");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(7,$wenzel,'active',0)");
    $blocked = $assignment->inspect();
    tenderUserRoleAssert(!$blocked['can_apply'] && count($blocked['problems']) === 1, 'Unmapped active user did not stop assignment');

    echo "Tenant tender user roles: precedence, audit, disabled activation, idempotency and conflict stop passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    tenderUserRoleRemoveDirectory($evidenceParent);
}
