<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadLinkController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadLinkSearchService.php');
$legacy = (string) file_get_contents($root.'/public/index.php');

foreach ([
    "->get('/system/leads/link-search', [LeadLinkController::class, 'search'], 'customers.view', true)" => $routes,
    'function search(): void' => $controller,
    "Auth::requirePermission('customers.view')" => $service,
    'Cache-Control: no-store' => $service,
    "mb_strlen(\$query, 'UTF-8') > 120" => $service,
    '$guard++ < 5000' => $service,
    'Kreisverknüpfung' => $service,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing lead link-search invariant: {$needle}\n");
        exit(1);
    }
}
if (str_contains($legacy, "if (\$path === '/system/leads/link-search')") || str_contains($legacy, "if(\$path==='/system/leads/link-search')")) {
    fwrite(STDERR, "Legacy lead link-search route remains active.\n");
    exit(1);
}
foreach (['Kreisverknüpfung erzeugen', '$childrenMap[$mapParent][]', '$guard++ < 5000'] as $needle) {
    if (str_contains($legacy, $needle)) {
        fwrite(STDERR, "Legacy lead link-search implementation remains: {$needle}\n");
        exit(1);
    }
}

echo "lead_link_search_new_structure_test: ok\n";
