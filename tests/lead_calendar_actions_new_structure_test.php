<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadCalendarActionController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadCalendarActionService.php');
$service .= (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadCalendarActionController.php');
$legacy = (string) file_get_contents($root.'/public/index.php');

$routesExpected = [
    "->post('/admin/leads/calendar/pull-all', [LeadCalendarActionController::class, 'pullAll'], 'customers.edit')",
    "->get('/admin/leads/pull', [LeadCalendarActionController::class, 'pull'], 'customers.edit')",
    "->post('/admin/leads/calendar/sync-all', [LeadCalendarActionController::class, 'syncAll'], 'customers.edit')",
    "->post('/admin/leads/calendar/resync-appointments', [LeadCalendarActionController::class, 'resyncAppointments'], 'customers.edit')",
    "->get('/admin/leads/sync', [LeadCalendarActionController::class, 'sync'], 'customers.edit')",
    "->post('/admin/leads/recreate-outlook', [LeadCalendarActionController::class, 'recreateOutlook'], 'customers.edit')",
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

foreach (['/admin/leads/calendar/pull-all', '/admin/leads/pull', '/admin/leads/calendar/sync-all', '/admin/leads/calendar/resync-appointments', '/admin/leads/sync', '/admin/leads/recreate-outlook'] as $path) {
    if (str_contains($legacy, "if(\$path==='{$path}'")) {
        fwrite(STDERR, "Legacy calendar action remains: {$path}\n");
        exit(1);
    }
}

echo "lead_calendar_actions_new_structure_test: ok\n";
