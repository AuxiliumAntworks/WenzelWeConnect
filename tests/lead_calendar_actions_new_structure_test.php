<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadCalendarActionController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadCalendarActionService.php');
$service .= (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadCalendarActionController.php');
$legacy = (string) file_get_contents($root.'/public/index.php');

$routesExpected = [
    "->post('/system/leads/calendar/pull-all', [LeadCalendarActionController::class, 'pullAll'], 'customers.edit')",
    "->get('/system/leads/pull', [LeadCalendarActionController::class, 'pull'], 'customers.edit', true)",
    "->post('/system/leads/calendar/sync-all', [LeadCalendarActionController::class, 'syncAll'], 'customers.edit')",
    "->post('/system/leads/calendar/resync-appointments', [LeadCalendarActionController::class, 'resyncAppointments'], 'customers.edit')",
    "->get('/system/leads/sync', [LeadCalendarActionController::class, 'sync'], 'customers.edit', true)",
    "->post('/system/leads/recreate-outlook', [LeadCalendarActionController::class, 'recreateOutlook'], 'customers.edit', true)",
];
foreach ($routesExpected as $needle) {
    if (!str_contains($routes, $needle)) {
        fwrite(STDERR, "Missing calendar action route: {$needle}\n");
        exit(1);
    }
}

foreach (['pullAll', 'pull', 'syncAll', 'resyncAppointments', 'sync', 'recreateOutlook'] as $method) {
    if (!str_contains($controller, "function {$method}(): void") || !str_contains($service, "function {$method}(): void")) {
        fwrite(STDERR, "Missing calendar action method: {$method}\n");
        exit(1);
    }
}

foreach (['csrf_check()', "Auth::requirePermission('customers.edit')", 'lead.outlook.pull_all', 'lead.outlook.sync_all', 'lead.outlook.recreate_requested'] as $needle) {
    if (!str_contains($service, $needle)) {
        fwrite(STDERR, "Missing calendar action invariant: {$needle}\n");
        exit(1);
    }
}

foreach (['/system/leads/calendar/pull-all', '/system/leads/pull', '/system/leads/calendar/sync-all', '/system/leads/calendar/resync-appointments', '/system/leads/sync', '/system/leads/recreate-outlook'] as $path) {
    if (str_contains($legacy, "if(\$path==='{$path}'")) {
        fwrite(STDERR, "Legacy calendar action remains: {$path}\n");
        exit(1);
    }
}

echo "lead_calendar_actions_new_structure_test: ok\n";
