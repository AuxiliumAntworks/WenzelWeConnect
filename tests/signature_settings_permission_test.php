<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/SignatureSettingsController.php');
$migration = file_get_contents($root.'/_database/migrations/231_signature_settings_permission.sql');
if ($controller === false || $migration === false) {
    fwrite(STDERR, "signature permission files could not be read\n");
    exit(1);
}

$loginGuard = strpos($controller, '\\require_login();');
$permissionGuard = strpos($controller, "Auth::requirePermission('settings.signatures');");
$databaseAccess = strpos($controller, 'Database::pdo()');
$schemaAccess = strpos($controller, '\\App\\Services\\UserSignatureSchemaService::ensure($pdo);');
if ($loginGuard === false || $permissionGuard === false || $databaseAccess === false || $schemaAccess === false) {
    fwrite(STDERR, "signature settings guards or protected operations are missing\n");
    exit(1);
}
if (!($loginGuard < $permissionGuard && $permissionGuard < $databaseAccess && $permissionGuard < $schemaAccess)) {
    fwrite(STDERR, "settings.signatures must be checked before database and signature schema access\n");
    exit(1);
}

foreach ([
    "'settings.signatures'",
    "r.code IN ('admin', 'superadmin', 'sysadmin')",
    'INSERT IGNORE INTO role_permissions',
    'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) {
        fwrite(STDERR, "migration requirement missing: ".$requiredSql."\n");
        exit(1);
    }
}

fwrite(STDOUT, "signature settings permission test passed\n");
