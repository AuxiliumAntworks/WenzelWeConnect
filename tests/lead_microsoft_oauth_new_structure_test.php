<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root . '/app/Http/routes.php');
$controller = (string) file_get_contents($root . '/app/Http/Controller/LeadMicrosoftOAuthController.php');
$service = $controller . file_get_contents($root.'/app/Services/M365ConnectionService.php');
$legacy = (string) file_get_contents($root . '/public/index.php');

$expectations = [
    "->get('/system/leads/microsoft/connect', [LeadMicrosoftOAuthController::class, 'connect'], Router::LOGIN)" => $routes,
    "->get('/system/leads/microsoft/callback', [LeadMicrosoftOAuthController::class, 'callback'], Router::LOGIN)" => $routes,
    "->post('/system/leads/microsoft/disconnect', [LeadMicrosoftOAuthController::class, 'disconnect'], Router::LOGIN)" => $routes,
    'function connect(): void' => $controller,
    'function callback(): void' => $controller,
    'function disconnect(): void' => $controller,
    'hash_equals($expected,$state)' => $service,
    '\App\Services\M365ScopeService::forMode' => $service,
    'Es wurde ein anderes Microsoft-Konto ausgewählt.' => $service,
    'csrf_check()' => $service,
];

foreach ($expectations as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing expected OAuth structure: {$needle}\n");
        exit(1);
    }
}

foreach (['connect', 'callback', 'disconnect'] as $action) {
    $legacyRoute = "if(\$path==='/system/leads/microsoft/{$action}'";
    if (str_contains($legacy, $legacyRoute)) {
        fwrite(STDERR, "Legacy OAuth route still exists: {$action}\n");
        exit(1);
    }
}

echo "lead_microsoft_oauth_new_structure_test: ok\n";
