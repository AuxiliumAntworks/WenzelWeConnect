<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$service = (string) file_get_contents($root.'/app/Services/LeadCalendarIntegrationService.php');
$legacy = (string) file_get_contents($root.'/public/index.php');
foreach ([
    "->get('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC)" => $routes,
    "->post('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC)" => $routes,
    "->get('/cron/lead-calendar-sync', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC)" => $routes,
    "\$_GET['validationToken']" => $service,
    'subscription_id=:sid AND client_state=:state' => $service,
    'hash_equals($expected, $provided)' => $service,
    "\$_SERVER['HTTP_X_CRON_KEY']" => $service,
    "HTTP_AUTHORIZATION" => $service,
    'cron_key_not_configured' => $service,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing lead calendar integration invariant: {$needle}\n");
        exit(1);
    }
}
foreach (['/webhooks/microsoft/lead-calendar', '/cron/lead-calendar-sync'] as $path) {
    if (str_contains($legacy, "if(\$path==='{$path}')")) {
        fwrite(STDERR, "Legacy calendar integration remains: {$path}\n");
        exit(1);
    }
}
echo "lead_calendar_integrations_new_structure_test: ok\n";
