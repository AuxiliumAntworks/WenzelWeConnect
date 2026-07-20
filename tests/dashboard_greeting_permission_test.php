<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/DashboardGreetingController.php');
$migration = file_get_contents($root.'/_database/migrations/232_dashboard_settings_permission.sql');
if ($controller === false || $migration === false) {
    fwrite(STDERR, "dashboard permission files could not be read\n");
    exit(1);
}

$loginGuard = strpos($controller, '\\require_login();');
$permissionGuard = strpos($controller, "Auth::requirePermission('settings.dashboard');");
$schemaGuard = strpos($controller, '\\require_offers_ready();');
$databaseAccess = strpos($controller, 'Database::pdo()');
if ($loginGuard === false || $permissionGuard === false || $schemaGuard === false || $databaseAccess === false) {
    fwrite(STDERR, "dashboard settings guards or protected operations are missing\n");
    exit(1);
}
if (!($loginGuard < $permissionGuard && $permissionGuard < $schemaGuard && $permissionGuard < $databaseAccess)) {
    fwrite(STDERR, "settings.dashboard must be checked before schema and database access\n");
    exit(1);
}

foreach ([
    "'settings.dashboard'",
    "r.code IN ('admin', 'superadmin', 'sysadmin')",
    'INSERT IGNORE INTO role_permissions',
    'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) {
        fwrite(STDERR, "migration requirement missing: ".$requiredSql."\n");
        exit(1);
    }
}

fwrite(STDOUT, "dashboard greeting permission test passed\n");
