<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root.'/app/Http/routes.php');
$legacy = file_get_contents($root.'/public/index.php');
$offerService = file_get_contents($root.'/app/Services/IntermodalOfferService.php');
$routingService = file_get_contents($root.'/app/Services/IntermodalRoutingService.php');
$mapService = file_get_contents($root.'/app/Services/IntermodalMapService.php');
$renderer = file_get_contents($root.'/app/Services/IntermodalRenderer.php');
$diagnostics = file_get_contents($root.'/app/Services/IntermodalDiagnosticsService.php');
if (!is_string($routes) || !is_string($legacy)
    || !is_string($offerService) || !is_string($routingService) || !is_string($mapService)
    || !is_string($renderer) || !is_string($diagnostics)) {
    throw new RuntimeException('intermodal structure sources unavailable');
}

// Seit 05.11.2026 (keine Karte/kein Transportdiagramm): Karten-, Such- und Diagnoserouten sowie die
// Streckenvorschläge der Einstellungen sind entfernt; die Services bleiben ohne HTTP-Zugang bestehen.
foreach (['/system/intermodal/place-search','/system/intermodal/road-route','/system/intermodal/geocode','/system/intermodal/pdf-map-diagnostics','/system/settings/intermodal/proposal','/system/settings/intermodal/template'] as $path) {
    if (str_contains($routes, "'".$path."'")) {
        throw new RuntimeException('removed intermodal route still registered: '.$path);
    }
}
if (is_file($root.'/app/Http/Controller/IntermodalController.php') || str_contains($routes, 'IntermodalController::class')) {
    throw new RuntimeException('IntermodalController must be removed');
}
if (is_file($root.'/app/Views/intermodal/pdf-map-diagnostics.php')) {
    throw new RuntimeException('intermodal diagnostics view must be removed');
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
// Terminalverwaltung ohne Adresssuche und Koordinaten; gespeicherte Koordinaten werden nie überschrieben.
$terminalController = (string)file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$terminalView = (string)file_get_contents($root.'/app/Views/settings/intermodal-terminals.php');
if (preg_match('/UPDATE offer_intermodal_terminals SET[^\'"]*latitude/', $terminalController) || str_contains($terminalController, "\$_POST['latitude']")) {
    throw new RuntimeException('terminal save must not change stored coordinates');
}
if (str_contains($terminalView, 'latitude') || str_contains($terminalView, 'intermodalTerminalSearch') || is_file($root.'/public/assets/admin/intermodal-terminal-settings.js')) {
    throw new RuntimeException('terminal search/coordinates must be removed from the UI');
}

// Grundmandant GM-1 (25.11.2026): further tenants without the intermodal overview go back to the settings overview.
if (!str_starts_with($terminalView, "<?php \\App\\Http\\TenantAreaBoundary::opens('/system/settings/intermodal') ? \\page_back_action('/system/settings/intermodal','Zur Intermodal-Übersicht') : \\page_back_action('/system/settings/offers','Zurück zu den Einstellungen');page_start(") || str_contains($terminalView, 'href="/system/settings/intermodal"><span uk-icon="arrow-left">')) {
    throw new RuntimeException('terminal page back action must use page_back_action in the page header');
}
foreach (['public/assets/admin/intermodal-form.js','public/assets/admin/intermodal-map.js','app/Views/intermodal/map.php'] as $legacyFile) {
    if (is_file($root.'/'.$legacyFile)) { throw new RuntimeException('unused legacy map file must be removed: '.$legacyFile); }
}
if (str_contains($renderer, 'leafletPreviewHtml')) { throw new RuntimeException('map preview renderer must be removed'); }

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
