<?php
declare(strict_types=1);
// Customer action rights in tenant scope 'customers' (Paket B, decision B2). Isolated synthetic local MariaDB only.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Tenancy\{CustomerActionCatalog,CustomerActionPermissionResolver};

function customerRightAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
customerRightAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
customerRightAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
customerRightAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_customer_rights_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED) ENGINE=InnoDB");
    $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/340_tenant_administration.sql'));
    $pdo->exec("CREATE TABLE IF NOT EXISTS tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB");
    // Users: 1 sysadmin (no membership), 2..6 one per role in tenant 2, 7 disabled, 8 member of tenant 3 only.
    $pdo->exec("INSERT INTO users VALUES(1,'Sysadmin','active'),(2,'Admin','active'),(3,'Innendienst','active'),(4,'Kundenbetreuer','active'),(5,'Disponent','active'),(6,'Leser','active'),(7,'Gesperrt','disabled'),(8,'Andere','active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
    $pdo->exec("INSERT INTO user_roles VALUES(1,1)");
    $tenants = array_column($pdo->query("SELECT id,code FROM app_tenants")->fetchAll(), 'id', 'code');
    $gm = (int)$tenants['globalmind']; $wc = (int)$tenants['wecombi'];
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id IN ($gm,$wc)");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($gm,1),($wc,1)");
    // Install the role standards exactly as the setup service will do (generic per tenant).
    foreach ([$gm, $wc] as $tenant) {
        $pdo->prepare("INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?, 'customers', 1)")->execute([$tenant]);
        $pdo->prepare("INSERT INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?, 'customers', 1)")->execute([$tenant]);
        foreach (CustomerActionCatalog::ROLE_LEVELS as $code => $level) {
            $pdo->prepare('INSERT INTO tenant_roles(tenant_id,code,name) VALUES(?,?,?)')->execute([$tenant, $code, $code]);
            $role = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?, 'customers',?)")->execute([$tenant, $role, $level]);
            foreach (CustomerActionCatalog::roleActions()[$code] as $action) $pdo->prepare("INSERT INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?, 'customers',?,1)")->execute([$tenant, $role, $action]);
        }
    }
    $roleId = static fn(int $tenant, string $code): int => (int)$pdo->query("SELECT id FROM tenant_roles WHERE tenant_id=$tenant AND code='$code'")->fetchColumn();
    foreach ([2=>'admin',3=>'sales_internal',4=>'sales_external',5=>'disponent',6=>'viewer',7=>'admin'] as $user => $code) {
        $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(?,?,'active')")->execute([$user, $gm]);
        $pdo->prepare('INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(?,?,?)')->execute([$user, $gm, $roleId($gm, $code)]);
    }
    $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(8,?,'active')")->execute([$wc]);
    $pdo->prepare('INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(8,?,?)')->execute([$wc, $roleId($wc, 'admin')]);

    $resolver = new CustomerActionPermissionResolver($pdo);
    $can = static fn(int $user, int $tenant, string $action): bool => $resolver->resolve($user, $tenant, $action)->permissionGranted;
    $write = ['action.customers.edit','action.customers.create','action.customers.master.edit','action.customers.contacts.edit','action.customers.addresses.edit'];
    // Decision B2 matrix.
    foreach ([2,3,4] as $user) foreach (['action.customers.view','action.customers.export',...$write] as $action) customerRightAssert($can($user, $gm, $action), "User $user must have $action");
    foreach ([5,6] as $user) {
        customerRightAssert($can($user, $gm, 'action.customers.view') && $can($user, $gm, 'action.customers.export'), "User $user must read");
        foreach ([...$write, 'action.customers.delete'] as $action) customerRightAssert(!$can($user, $gm, $action), "User $user must not have $action");
    }
    customerRightAssert($can(2, $gm, 'action.customers.delete') && !$can(3, $gm, 'action.customers.delete') && !$can(4, $gm, 'action.customers.delete'), 'Delete only for admin');
    // Sysadmin without membership; disabled account; other tenant isolation.
    customerRightAssert($can(1, $gm, 'action.customers.delete') && $resolver->resolve(1, $gm, 'action.customers.view')->reason === 'sysadmin', 'Live sysadmin needs no grant');
    customerRightAssert(!$can(7, $gm, 'action.customers.view'), 'Disabled account must be denied');
    customerRightAssert(!$can(2, $wc, 'action.customers.view') && !$can(8, $gm, 'action.customers.view') && $can(8, $wc, 'action.customers.delete'), 'Tenants must stay separated');
    // Personal override and revocation take effect immediately.
    $pdo->prepare("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(4,?, 'customers','action.customers.master.edit',0)")->execute([$gm]);
    customerRightAssert(!$can(4, $gm, 'action.customers.master.edit') && $resolver->resolve(4, $gm, 'action.customers.master.edit')->reason === 'personal_denial', 'Personal denial must win');
    $pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(6,?, 'customers',3)")->execute([$gm]);
    $pdo->prepare("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(6,?, 'customers','action.customers.contacts.edit',1)")->execute([$gm]);
    customerRightAssert($can(6, $gm, 'action.customers.contacts.edit') && !$can(6, $gm, 'action.customers.master.edit'), 'Personal grant must extend exactly one action');
    $pdo->prepare('DELETE FROM tenant_user_roles WHERE user_id=3 AND tenant_id=?')->execute([$gm]);
    customerRightAssert(!$can(3, $gm, 'action.customers.view'), 'Role revocation must take effect immediately');
    // Technical gates: disabled scope, disabled policy, unreleased workspace.
    $pdo->prepare("UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=? AND scope_code='customers'")->execute([$gm]);
    customerRightAssert(!$can(2, $gm, 'action.customers.view'), 'Disabled action policy must deny');
    $pdo->prepare("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=? AND scope_code='customers'")->execute([$gm]);
    $pdo->prepare('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=?')->execute([$gm]);
    customerRightAssert(!$can(2, $gm, 'action.customers.view') && !$can(1, $gm, 'action.customers.view'), 'Unreleased workspace must deny everyone, also sysadmin');
    try { $resolver->resolve(2, $gm, 'action.customers.unknown'); throw new LogicException('Unknown action accepted'); } catch (InvalidArgumentException) {}
    echo "PASS: decision B2 role matrix, admin-only delete, live sysadmin, disabled account, tenant separation, personal denial/grant, role revocation, policy and workspace gates, unknown action.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
