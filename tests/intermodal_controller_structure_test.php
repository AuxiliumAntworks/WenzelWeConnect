<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root.'/app/Http/routes.php');
$controller = file_get_contents($root.'/app/Http/Controller/IntermodalController.php');
$legacy = file_get_contents($root.'/public/index.php');
$offerService = file_get_contents($root.'/app/Services/IntermodalOfferService.php');
$routingService = file_get_contents($root.'/app/Services/IntermodalRoutingService.php');
$mapService = file_get_contents($root.'/app/Services/IntermodalMapService.php');
$renderer = file_get_contents($root.'/app/Services/IntermodalRenderer.php');
$diagnostics = file_get_contents($root.'/app/Services/IntermodalDiagnosticsService.php');
$diagnosticsView = file_get_contents($root.'/app/Views/intermodal/pdf-map-diagnostics.php');
if (!is_string($routes) || !is_string($controller) || !is_string($legacy)
    || !is_string($offerService) || !is_string($routingService) || !is_string($mapService)
    || !is_string($renderer) || !is_string($diagnostics) || !is_string($diagnosticsView)) {
    throw new RuntimeException('intermodal structure sources unavailable');
}

foreach ([
    "\$router->get('/system/intermodal/place-search', [IntermodalController::class, 'placeSearch'], 'offers.edit');",
    "\$router->get('/system/intermodal/road-route', [IntermodalController::class, 'roadRoute'], 'offers.edit');",
    "\$router->get('/system/intermodal/geocode', [IntermodalController::class, 'geocode'], 'offers.edit');",
    "\$router->get('/system/intermodal/pdf-map-diagnostics', [IntermodalController::class, 'pdfMapDiagnostics'], 'offers.edit');",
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

foreach ([
    [$offerService, ['final class IntermodalOfferService', 'public static function effectiveData(', 'public static function dataFromPost(', 'public static function terminalById(']],
    [$routingService, ['final class IntermodalRoutingService', 'public static function nominatimSearch(', 'public static function roadRoute(', 'public static function geocodeAddress(']],
    [$mapService, ['final class IntermodalMapService', 'public static function pdfRealMapPlan(', 'public static function pdfRailRouteGeometry(', 'public static function pdfMapStorageRoot(']],
    [$renderer, ['final class IntermodalRenderer', 'public static function formHtml(', 'public static function pdfHtml(', 'public static function plain(']],
    [$diagnostics, ['final class IntermodalDiagnosticsService', 'public static function build(', 'private static function networkCheck(']],
] as [$source, $requiredFragments]) {
    foreach ($requiredFragments as $requiredFragment) {
        if (!str_contains($source, $requiredFragment)) {
            throw new RuntimeException('extracted intermodal component is incomplete: '.$requiredFragment);
        }
    }
}

if (str_contains($legacy, 'function offer_intermodal_')) {
    throw new RuntimeException('intermodal global functions must not remain in public/index.php');
}
if (preg_match('/\\?offer_intermodal_[a-z0-9_]+\s*\(/i', $controller)) {
    throw new RuntimeException('IntermodalController must use the extracted services');
}
if (!str_contains($controller, 'IntermodalDiagnosticsService::build($_GET)')
    || !str_contains($controller, "render('intermodal/pdf-map-diagnostics'")) {
    throw new RuntimeException('intermodal diagnostics must be separated into service and view');
}
if (!str_contains($diagnosticsView, 'Intermodal PDF-Karte: Diagnose')) {
    throw new RuntimeException('intermodal diagnostics view is incomplete');
}

require_once $root.'/vendor/autoload.php';
$emptyData = \App\Services\IntermodalOfferService::emptyData();
if (($emptyData['title'] ?? '') !== 'Intermodale Zustellung' || count($emptyData['stops'] ?? []) !== 4) {
    throw new RuntimeException('intermodal offer defaults changed during extraction');
}
$point = \App\Services\IntermodalMapService::stationPoint(['latitude'=>'48,2082', 'longitude'=>'16,3738']);
if ($point !== [48.2082, 16.3738]) {
    throw new RuntimeException('intermodal coordinate normalization changed during extraction');
}
$places = \App\Services\IntermodalRoutingService::normalizePlaceResults([[
    'lat'=>'48.2',
    'lon'=>'16.3',
    'display_name'=>'Wien, Österreich',
    'address'=>['city'=>'Wien', 'country_code'=>'at'],
]]);
if (($places[0]['city'] ?? '') !== 'Wien' || ($places[0]['country'] ?? '') !== 'AT') {
    throw new RuntimeException('intermodal place normalization changed during extraction');
}

foreach (['place-search', 'road-route', 'geocode', 'pdf-map-diagnostics'] as $path) {
    if (str_contains($legacy, "if (\$path === '/system/intermodal/".$path."')")) {
        throw new RuntimeException('legacy intermodal route remains: '.$path);
    }
}

echo "intermodal controller structure test passed\n";
