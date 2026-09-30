<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php');
$service = (string)file_get_contents($root.'/app/Services/SystemCompatibilityService.php');
$view = (string)file_get_contents($root.'/app/Views/system/compatibility.php');
$backups = (string)file_get_contents($root.'/app/Views/settings/backups.php');

foreach ([
    [$routes, "'/system/system/compatibility'"],
    [$routes, 'Router::SUPERADMIN'],
    [$controller, 'public function compatibility(): void'],
    [$controller, 'current_user_is_superadmin()'],
    [$controller, 'SystemCompatibilityService'],
    [$controller, 'System compatibility report failed'],
    [$service, 'Prüfgruppe konnte nicht vollständig ausgeführt werden'],
    [$service, 'PhpRuntime::supports(PHP_VERSION)'],
    [$service, 'PhpRuntime::CONSTRAINT'],
    [$service, 'composer.lock'],
    [$service, 'schema_migrations'],
    [$service, 'Schema-Kompatibilität'],
    [$service, 'Historische Installation ohne Migrationsprotokoll'],
    [$service, 'default_sales_contact_id'],
    [$service, 'offer_approvals'],
    [$service, "'Aktualität'=>fn() =>"],
    [$service, 'Neuere stabile Version verfügbar'],
    [$service, 'https://www.php.net/releases/'],
    [$service, 'https://downloads.mariadb.org/rest-api/mariadb/'],
    [$service, 'https://repo.packagist.org/p2/'],
    [$service, 'CURLOPT_TIMEOUT=>5'],
    [$service, 'hash_file'],
    [$service, 'is_writable'],
    [$service, 'QR-Code-Funktionstest'],
    [$service, 'PDF-Kompatibilität'],
    [$service, "'Backup'=>fn() =>"],
    [$service, 'checkBackupPrerequisites'],
    [$service, 'MariaDB/MySQL-Dump'],
    [$service, 'OneDrive-Übertragung'],
    [$service, 'ZIP-Archive'],
    [$service, 'PHP-Prozessfunktionen'],
    [$service, 'bewusst ohne zusätzliches ZIP-Passwort'],
    [$service, 'BACKUP_SCRIPT'],
    [$service, 'processStarts'],
    [$service, "proc_open([\$command, '--version']"],
    [$service, 'RCLONE_CONFIG_FILE'],
    [$service, 'E-Mail-Reporting'],
    [$service, 'weconnect@wenzel-logistics.com'],
    [$service, 'BACKUP_REPORT_URL'],
    [$service, 'parse_ini_file'],
    [$service, 'hostPathForCheck'],
    [$view, 'Bei Installationen mit Migrationsprotokoll'],
    [$view, 'direkt anhand der benötigten Tabellen und Spalten beurteilt'],
    [$view, 'verfügbare Updates sind Hinweise und keine Kompatibilitätsfehler'],
    [$view, "page_start('Kompatibilitätsprüfung'"],
    [$controller, "\$this->render('system/compatibility', get_defined_vars())"],
    [$backups, 'href="/system/system/compatibility"'],
    [$backups, 'Voraussetzungen prüfen'],
] as [$source, $needle]) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('system compatibility integration missing: '.$needle);
    }
}

if (str_contains($service, '->migrate(') || str_contains($service, '->exec(')) {
    throw new RuntimeException('system compatibility check must remain read-only');
}

if (str_contains($service, "'error', 'Tabelle schema_migrations fehlt'")) {
    throw new RuntimeException('missing migration history must not be reported as pending migrations');
}

echo "system compatibility check test passed\n";
