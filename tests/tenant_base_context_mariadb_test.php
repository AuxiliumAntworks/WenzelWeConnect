<?php
declare(strict_types=1);
// Grundmandant-Kontext „Verwaltung“ (ZM-2a, Nutzerentscheidungen 30.11.2026): switch TENANT_BASE_CONTEXT, eligibility
// (superadmin/sysadmin or a role permission of route group A, active account), only where the legacy owner is selectable,
// revision check, fail closed for business paths, boundary/navigation = basic functions + route group A, start page.
// Catalog checked against the registered routes. Isolated synthetic local MariaDB only.
// Run: DB_HOST=localhost DB_DATABASE=<any> DB_USERNAME=$(id -un) php -d pdo_mysql.default_socket=<isolated socket> <this file>
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';
use App\Database\MigrationRunner;
use App\Http\TenantAreaBoundary;
use App\Tenancy\{TenantBaseContext,TenantRequestContext,TenantWorkspace,PermissionConflict};

function bcAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$fails = static function (callable $fn, string $class): void { try { $fn(); } catch (Throwable $e) { bcAssert($e instanceof $class, 'Unexpected '.$e::class.': '.$e->getMessage()); return; } throw new RuntimeException('Expected '.$class); };

// 1. Catalog against the registered routes: group A = outside business areas under the administration prefixes.
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);
$permissions = []; $adminRoutes = 0;
foreach ($routes as $method => $paths) foreach ($paths as $path => $route) {
    if (!TenantBaseContext::adminPath($path)) continue;
    // Shared „G“ catalogues are reachable but not moved: their rights do not make a user eligible (decision 30.11.2026).
    if (App\Tenancy\TenantBaseCatalog::isCatalog($path)) continue;
    bcAssert(TenantAreaBoundary::area($path) === null || $path === TenantBaseContext::START || App\Tenancy\TenantBaseCatalog::isCatalog($path), 'Admin path inside a business area: '.$path);
    if ($path !== TenantBaseContext::START) ++$adminRoutes;
    foreach ((array)$route['access'] as $access) if (str_contains((string)$access, '.')) $permissions[(string)$access] = true;
}
ksort($permissions); $expected = TenantBaseContext::PERMISSIONS; sort($expected);
bcAssert(array_keys($permissions) === $expected, 'Permission list differs from route group A: '.json_encode(array_keys($permissions)));
bcAssert($adminRoutes >= 200, 'Route group A unexpectedly small: '.$adminRoutes);
foreach (['/system/users','/system/settings/mail','/system/system/cron-jobs','/system/tenant-permissions','/system/news/manage','/system/settings/offers','/system/settings/blocks','/system/settings/customer-types','/system/settings/tender-statuses','/system/settings/lead-statuses'] as $path) bcAssert(TenantBaseContext::adminPath($path), 'Missing admin path '.$path);
foreach (['/system/offers','/system/customers','/system/leads','/system/tools/freight-converter','/system/controlling/budget','/system/signature','/system/asset','/system/settings/text-templates','/system/news','/system/tenders'] as $path) bcAssert(!TenantBaseContext::adminPath($path), 'Not an admin path: '.$path);

// 2. Workspace, eligibility and boundary on the isolated MariaDB.
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
bcAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$database = 'weconnect_base_context_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
$oldEnv = $_ENV['TENANT_BASE_CONTEXT'] ?? null;
try {
    $pdo->exec('USE `'.$database.'`');
    // 1 sysadmin, 2 admin (settings.view), 3 plain user, 4 locked admin, 5 admin only in GlobalMind, 6 superadmin.
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'locked'),(5,'active'),(6,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    foreach (['tenant-foundation.sql','tenant-workspace.sql'] as $file) foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL)');
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec('CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100))');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED)');
    $pdo->exec("INSERT INTO roles VALUES(91,'sysadmin','Sysadmin'),(92,'admin','Admin'),(93,'plain','Plain'),(94,'superadmin','Superadmin')");
    $pdo->exec("INSERT INTO permissions VALUES(1,'settings.view'),(2,'customers.view')");
    $pdo->exec('INSERT INTO role_permissions VALUES(92,1),(92,2),(93,2)');
    $pdo->exec('INSERT INTO user_roles VALUES(1,91),(2,92),(3,93),(4,92),(5,92),(6,94)');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,1,'active'),(2,1,'active'),(2,2,'active'),(3,1,'active'),(4,1,'active'),(5,2,'active'),(6,1,'active')");
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,0)');
    $service = new TenantWorkspace($pdo);

    // Switch off: nothing changes.
    $_ENV['TENANT_BASE_CONTEXT'] = '0';
    $session = []; $state = $service->state(1, $session);
    bcAssert($state['base_available'] === false && $state['base'] === false, 'Switch off must not offer Verwaltung');
    $fails(fn() => $service->select(1, TenantBaseContext::SESSION_TENANT, $state['revision'], $session), DomainException::class);

    // Switch on: eligibility.
    $_ENV['TENANT_BASE_CONTEXT'] = '1';
    foreach ([1=>true, 2=>true, 3=>false, 4=>false, 6=>true] as $user => $expected) bcAssert(TenantBaseContext::eligible($pdo, $user) === $expected, 'Eligibility of user '.$user);
    $s = []; bcAssert($service->state(5, $s)['base_available'] === false, 'Legacy owner not selectable for the user: no Verwaltung');
    $s = []; bcAssert($service->state(3, $s)['base_available'] === false, 'Plain user: no Verwaltung');

    // Select, revision, fail closed for tenant paths.
    $session = []; $state = $service->state(2, $session);
    bcAssert($state['base_available'] === true, 'Admin gets Verwaltung');
    $old = $state['revision'];
    $service->select(2, TenantBaseContext::SESSION_TENANT, $old, $session);
    $state = $service->state(2, $session);
    bcAssert($state['base'] === true && $state['current'] === null && $state['revision'] !== $old, 'Verwaltung selected');
    $fails(fn() => $service->requireCurrent(2, 1, $session), DomainException::class);
    $fails(fn() => $service->select(2, 1, $old, $session), PermissionConflict::class);
    // Rights revoked: the choice falls back to no workspace (never to the previous no-context behaviour).
    $pdo->exec('DELETE FROM role_permissions WHERE role_id=92 AND permission_id=1');
    $state = $service->state(2, $session);
    bcAssert($state['base'] === false && $session['tenant_workspace']['tenant'] === 0, 'Revoked eligibility drops Verwaltung');
    $pdo->exec('INSERT INTO role_permissions VALUES(92,1)');

    // Boundary and navigation in the Verwaltung context.
    TenantRequestContext::reset(TenantBaseContext::requestContext(), true);
    bcAssert(TenantRequestContext::tenantId() === null && TenantRequestContext::base(), 'Context helpers');
    $run = static function (string $path): array { http_response_code(200); ob_start(); $ok = TenantAreaBoundary::enforce($path, true); $html = (string)ob_get_clean(); return [$ok, http_response_code(), $html]; };
    foreach (['/system/users','/system/settings/offers','/system/settings/mail','/system/help','/system/impressum','/system/profile'] as $path) bcAssert($run($path)[0] && TenantAreaBoundary::opens($path), 'Open in Verwaltung: '.$path);
    foreach (['/system/offers','/system/customers','/system/leads','/system/tenders','/system/controlling/budget','/system/tools/freight-converter','/system/signature'] as $path) {
        [$ok, $status, $html] = $run($path);
        bcAssert(!$ok && $status === 403 && str_contains($html, 'Verwaltung') && !TenantAreaBoundary::opens($path), 'Closed in Verwaltung: '.$path);
    }
    [$ok, $status] = $run('/system');
    bcAssert(!$ok && $status === 303, 'Dashboard leads to the settings overview');
    TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>[]], true);
    bcAssert(TenantRequestContext::tenantId() === 2 && !TenantRequestContext::base() && !$run('/system/users')[0], 'Other tenant unchanged: administration closed');
    TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>[]], true);
    bcAssert($run('/system/users')[0] && $run('/system/offers')[0], 'Legacy owner keeps everything in parallel');
    echo "tenant_base_context_mariadb_test: OK ($adminRoutes Verwaltungsrouten)\n";
} finally {
    if ($oldEnv === null) unset($_ENV['TENANT_BASE_CONTEXT']); else $_ENV['TENANT_BASE_CONTEXT'] = $oldEnv;
    TenantRequestContext::reset(null, false);
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
