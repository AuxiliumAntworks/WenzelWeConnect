<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$frontController = (string)file_get_contents($root.'/public/index.php');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php');
$view = (string)file_get_contents($root.'/app/Views/system/cron-jobs.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$leadService = (string)file_get_contents($root.'/app/Http/Controller/LeadCalendarIntegrationController.php');
$contactController = (string)file_get_contents($root.'/app/Http/Controller/CustomerContactController.php');
$cronController = (string)file_get_contents($root.'/app/Http/Controller/SystemCronController.php');
$cronAccess = file_get_contents($root.'/app/Services/CronAccessService.php');
$migration = (string)file_get_contents($root.'/_database/migrations/258_system_cron_key.sql');

foreach ([
    'function key(PDO $pdo, bool $create = false): string' => $cronAccess,
    'function provided(array $query, array $server): string' => $cronAccess,
    'HTTP_X_CRON_KEY' => $cronAccess,
    'HTTP_AUTHORIZATION' => $cronAccess,
    '->get(\'/system/system/cron-jobs\', [SystemAdministrationController::class, \'cronJobs\'], Router::SUPERADMIN)' => $routes,
    '->post(\'/system/system/cron-jobs\', [SystemAdministrationController::class, \'cronJobs\'], Router::SUPERADMIN)' => $routes,
    'function cronJobs(): void' => $controller,
    'Audit::log(\'system.cron_key_rotated\'' => $controller,
    'Gemeinsamer System-Cron-Schlüssel' => $view,
    'Aufgabentyp „PHP-Skript ausführen“ verwenden.' => $view,
    'Bestehende Aufgaben vom Typ „URL abrufen“' => $view,
    '$projectRoot = dirname(__DIR__, 3)' => $view,
    '$projectRoot.\'/public/cron/mssql-address-jobs/index.php\'' => $view,
    '$projectRoot.\'/public/cron/contact-data-completion/index.php\'' => $view,
    '$projectRoot.\'/public/cron/address0-bmd-import/index.php\'' => $view,
    '/system/system/cron-jobs' => $layout,
    'App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $leadService,
    '\\App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $contactController,
    '\'system_cron_key\'' => $migration,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('System-Cron-Invariante fehlt: '.$needle);
    }
}

foreach ([
    '/cron/shippingnet-companies',
    '/cron/monthly-vat-check',
    '/cron/mssql-address-jobs',
    '/cron/address0-bmd-import',
    '/cron/contact-data-completion',
    '/cron/sales-reminders',
] as $cronPath) {
    if (!str_contains($routes,"'{$cronPath}'")) { throw new RuntimeException('Deklarativer Cron-Endpunkt fehlt: '.$cronPath); }
    if (!str_contains($cronController,'App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())') || !str_contains($cronController,'App\\Services\\CronAccessService::provided($_GET, $_SERVER)')) {
        throw new RuntimeException('Cron-Endpunkt verwendet nicht den Systemschlüssel: '.$cronPath);
    }
    if (str_contains($frontController,"if (\$path === '{$cronPath}')")) { throw new RuntimeException('Cron-Endpunkt liegt noch im Frontcontroller: '.$cronPath); }
}

foreach (glob($root.'/public/cron/*/index.php') ?: [] as $wrapperFile) {
    $wrapper = (string)file_get_contents($wrapperFile);
    if (!str_contains($wrapper, '--key=')) {
        throw new RuntimeException('Cron-Wrapper unterstützt --key nicht: '.$wrapperFile);
    }
}

foreach ([
    'revenue_import_cron_key',
    'lead_calendar_cron_key',
    'contact_data_completion_cron_key',
    'monthly_vat_check_cron_key',
    'mssql_address_queue_cron_key',
    'offer_sales_reminder_cron_key',
    'address0_bmd_import_cron_key',
] as $legacyKey) {
    foreach ([$frontController, $leadService, $contactController] as $runtimeSource) {
        if (str_contains($runtimeSource, $legacyKey)) {
            throw new RuntimeException('Legacy-Cron-Schlüssel wird noch zur Laufzeit verwendet: '.$legacyKey);
        }
    }
}

echo 'system cron key test passed
';
