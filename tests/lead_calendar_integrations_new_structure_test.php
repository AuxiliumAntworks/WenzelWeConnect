<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$service = (string) file_get_contents($root.'/app/Services/LeadCalendarIntegrationService.php');
$service .= (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadCalendarIntegrationController.php');
$settingsView = (string) file_get_contents($root.'/app/Views/system/oauth-login.php');
$legacy = (string) file_get_contents($root.'/public/index.php');
$legacy .= (string)file_get_contents(__DIR__.'/../app/Services/LeadCalendarAutoService.php');
foreach ([
    '->get(\'/webhooks/microsoft/lead-calendar\', [LeadCalendarIntegrationController::class, \'webhook\'], Router::PUBLIC)' => $routes,
    '->post(\'/webhooks/microsoft/lead-calendar\', [LeadCalendarIntegrationController::class, \'webhook\'], Router::PUBLIC)' => $routes,
    '->get(\'/cron/lead-calendar-sync\', [LeadCalendarIntegrationController::class, \'cron\'], Router::PUBLIC)' => $routes,
    '$_GET[\'validationToken\']' => $service,
    'hash_equals((string)$subscription[\'client_state\'], $clientState)' => $service,
    'hash_equals($expected, $provided)' => $service,
    'App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $service,
    'App\\Services\\CronAccessService::provided($_GET, $_SERVER)' => $service,
    'cron_key_not_configured' => $service,
    'header(\'Cache-Control: no-store\')' => $service,
    'microtime(true) + 30.0' => $service,
    'GraphClient::setDeadline($deadline)' => $service,
    '?float $deadline=null' => $legacy,
    '\'partial\'=>false' => $legacy,
    'COALESCE(outlook_sync_status,"")<>"synced"' => $legacy,
    'LIMIT 25' => $legacy,
    'Zeitbudget des Kalender-Cronlaufs ausgeschöpft' => file_get_contents($root.'/app/Services/GraphClient.php'),
    '/system/system/cron-jobs' => $settingsView,
    'System-Cron-Schlüssel' => $settingsView,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing lead calendar integration invariant: {$needle}\n");
        exit(1);
    }
}
if (str_contains($settingsView, '/cron/lead-calendar-sync?key=')) {
    fwrite(STDERR, 'Cron-Schlüssel darf nicht mehr als URL-Parameter empfohlen werden.
');
    exit(1);
}
foreach (['/webhooks/microsoft/lead-calendar', '/cron/lead-calendar-sync'] as $path) {
    if (str_contains($legacy, "if(\$path==='{$path}')")) {
        fwrite(STDERR, "Legacy calendar integration remains: {$path}\n");
        exit(1);
    }
}
echo 'lead_calendar_integrations_new_structure_test: ok
';
