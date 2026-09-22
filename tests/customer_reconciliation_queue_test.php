<?php

declare(strict_types=1);

$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerReconciliationQueueService.php');
$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/CustomerReconciliationController.php');
$routes = (string)file_get_contents(__DIR__.'/../app/Http/routes.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customer-reconciliation/progress.php');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/271_customer_reconciliation_queue.sql');

foreach (['function enqueue', 'function processBatch', '$batchSize = 15', "status='failed'", "status='analyzed'"] as $needle) {
    if (!str_contains($service, $needle)) throw new RuntimeException('Queue-Service unvollständig: '.$needle);
}
foreach (['/system/tools/customer-reconciliation/progress', '/system/tools/customer-reconciliation/process'] as $path) {
    if (!str_contains($routes, $path)) throw new RuntimeException('Queue-Route fehlt: '.$path);
}
if (!str_contains($controller, 'function progress') || !str_contains($controller, 'function process')) throw new RuntimeException('Queue-Controlleraktionen fehlen.');
if (!str_contains($view, 'reconciliationProgress') || !str_contains($view, 'processNext')) {
    throw new RuntimeException('Fortschrittsanzeige oder Stapelverarbeitung fehlt.');
}
if (!str_contains($migration, 'customer_reconciliation_jobs')) {
    throw new RuntimeException('Queue-Migration fehlt.');
}

echo "customer reconciliation queue test passed\n";
