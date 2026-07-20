<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$required = [
    'app/Http/Router.php',
    'app/Http/routes.php',
    'app/Http/Controller/AbstractController.php',
    'app/Http/Controller/DesignPatternController.php',
    'app/Http/Controller/DesignSystemController.php',
    'app/Http/Controller/ReferenceDataToolsController.php',
    'app/Http/Controller/RevenueController.php',
    'app/Http/Controller/RouteDistanceController.php',
    'app/Views/ViewRenderer.php',
    'app/Views/settings/design-patterns.php',
    'app/Views/settings/design-system.php',
    'app/Views/customer-addresses/index.php',
    'app/Views/customer-contacts/index.php',
    'app/Views/customers/index.php',
    'app/Views/revenue/kpi-card.php',
    'app/Views/revenue/summary-table.php',
    'app/Views/tools/exchange-rates.php',
    'app/Views/tools/fuel-table.php',
    'app/Views/tools/route-distance.php',
    'app/Services/DashboardReferenceDataService.php',
    'app/Services/ContactDataCompletionService.php',
    'public/cron/contact-data-completion/index.php',
    'app/Services',
    'public/assets/admin',
    'public/assets/admin/design-patterns.css',
    'public/assets/admin/row-link.js',
    'public/assets/admin/route-distance.css',
    'public/assets/admin/route-distance.js',
];

$failed = false;
foreach ($required as $relativePath) {
    $path = $root.'/'.$relativePath;
    if (!file_exists($path)) {
        fwrite(STDERR, "[FAIL] Fehlt: {$relativePath}\n");
        $failed = true;
        continue;
    }
    fwrite(STDOUT, "[OK] {$relativePath}\n");
}

$index = $root.'/public/index.php';
if (is_file($index)) {
    $lineCount = count(file($index) ?: []);
    fwrite(STDOUT, "[INFO] public/index.php: {$lineCount} Zeilen\n");
    fwrite(STDOUT, "[INFO] Phase 2/3/4: Neue Fachlogik in Controller/Services/Views anlegen; RouteDistance ist extrahiert, Revenue-Views werden schrittweise ausgelagert.\n");
}

exit($failed ? 1 : 0);
