<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root.'/app/Http/routes.php');
$controller = file_get_contents($root.'/app/Http/Controller/IntermodalController.php');
$legacy = file_get_contents($root.'/public/index.php');
if (!is_string($routes) || !is_string($controller) || !is_string($legacy)) {
    throw new RuntimeException('intermodal structure sources unavailable');
}

foreach ([
    "\$router->get('/admin/intermodal/place-search', [IntermodalController::class, 'placeSearch'], 'offers.edit');",
    "\$router->get('/admin/intermodal/road-route', [IntermodalController::class, 'roadRoute'], 'offers.edit');",
    "\$router->get('/admin/intermodal/geocode', [IntermodalController::class, 'geocode'], 'offers.edit');",
    "\$router->get('/admin/intermodal/pdf-map-diagnostics', [IntermodalController::class, 'pdfMapDiagnostics'], 'offers.edit');",
] as $route) {
    if (!str_contains($routes, $route)) {
        throw new RuntimeException('declarative intermodal route missing: '.$route);
    }
}

foreach (['placeSearch', 'roadRoute', 'geocode', 'pdfMapDiagnostics'] as $method) {
    if (!str_contains($controller, 'function '.$method.'(')) {
        throw new RuntimeException('intermodal controller method missing: '.$method);
    }
}

foreach (['place-search', 'road-route', 'geocode', 'pdf-map-diagnostics'] as $path) {
    if (str_contains($legacy, "if (\$path === '/admin/intermodal/".$path."')")) {
        throw new RuntimeException('legacy intermodal route remains: '.$path);
    }
}

echo "intermodal controller structure test passed\n";
