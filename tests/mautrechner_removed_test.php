<?php
declare(strict_types=1);
// Mautrechner entfernt (Nutzerauftrag 05.11.2026): Entfernungsberechnung und Kundenrouten bleiben,
// Fahrzeugangaben, Mautschätzung, Mautnetz-/Länderaufteilung und Mauteinstellungen entfallen.
// Isoliert: synthetische PDO, kein Netzwerk, keine Produktivdatenbank.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) require $path;
    }
});

$root = dirname(__DIR__);
$checks = 0;
$check = static function (bool $ok, string $why) use (&$checks): void { $checks++; if (!$ok) throw new RuntimeException($why); };

foreach ([
    'app/Http/Controller/TollSettingsController.php', 'app/Services/Toll', 'app/Services/TollNetwork', 'app/Services/RouteAreas',
    'app/Views/settings/toll.php', 'app/Views/settings/toll-tariffs.php', 'app/Views/tools/toll-vehicle.php',
    'tools/import-toll-rates.php', 'tools/route-areas', 'tools/toll-network', 'data/route-areas', 'data/toll-network', 'data/toll-tariffs',
] as $removed) {
    $check(!file_exists($root.'/'.$removed), 'Entfernter Mautbestandteil noch vorhanden: '.$removed);
}

$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$check(!str_contains($routes, '/system/settings/toll') && !str_contains($routes, 'TollSettingsController'), 'Mauteinstellungsroute noch registriert');
foreach (['show', 'addressSearch', 'calculate', 'save', 'delete'] as $method) {
    $check(str_contains($routes, "[RouteDistanceController::class, '$method']"), 'Entfernungsberechnung-Route fehlt: '.$method);
}

$nav = (string)file_get_contents($root.'/app/Admin/NavigationCatalog.php');
$check(str_contains($nav, "['/system/tools/route-distance', 'Entfernungsberechnung', 'world']") && !str_contains($nav, 'Mautrechner'), 'Werkzeugmenü nicht auf Entfernungsberechnung');
foreach (['app/Admin/SettingsNavigationCatalog.php', 'app/Admin/SettingsNavigation.php'] as $file) {
    $source = (string)file_get_contents($root.'/'.$file);
    $check(!str_contains($source, 'settings/toll') && !str_contains($source, 'Mautrechner') && !str_contains($source, 'TenantTollSettings'), 'Mauteinstellung noch in '.$file);
}

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!in_array($file->getExtension(), ['php'], true)) continue;
    $source = (string)file_get_contents($file->getPathname());
    foreach (['Services\\Toll\\', 'TollNetwork\\', 'RouteAreas\\', 'toll_vehicle', 'toll_estimate', 'toll_network'] as $needle) {
        $check(!str_contains($source, $needle), 'Mautbezug '.$needle.' in '.substr($file->getPathname(), strlen($root) + 1));
    }
}
$js = (string)file_get_contents($root.'/public/assets/admin/route-distance.js');
$view = (string)file_get_contents($root.'/app/Views/tools/route-distance.php');
foreach (['toll', 'vehicle', 'breakdown', 'Maut'] as $needle) {
    $check(stripos($js, $needle) === false, 'Mautbezug im JavaScript: '.$needle);
    $check(stripos($view, $needle) === false, 'Mautbezug in der View: '.$needle);
}
$check(str_contains($view, "page_back_action('/system', 'Zurück zur Übersicht')") && str_contains($view, "page_start('Entfernungsberechnung')"), 'Seitenkopf der Entfernungsberechnung verändert');
$check(str_contains($js, 'function routeSignature(card)') && str_contains($js, 'Die Eingaben wurden geändert. Bitte neu berechnen.'), 'Schutz gegen veraltete Berechnungsergebnisse fehlt');

$service = (string)file_get_contents($root.'/app/Services/RouteDistanceService.php');
$check(str_contains($service, "'overview' => 'false',") && !str_contains($service, "'geometries'") && !str_contains($service, "'annotations'"), 'OSRM-Abfrage lädt weiterhin Geometrie');
$check(str_contains($service, "'driving-v1',") && !str_contains($service, 'UPDATE route_distance_cache'), 'Routencache nicht auf reine Entfernung zurückgeführt');

final class RemovedTollPDO extends PDO {
    public array $executed = []; public int $geo = 0;
    public function __construct() {}
    public function exec(string $statement): int|false { return 0; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new RemovedTollStatement($this, $query); }
    public function lastInsertId(?string $name = null): string|false { return '42'; }
}
final class RemovedTollStatement extends PDOStatement {
    public function __construct(private RemovedTollPDO $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->db->executed[] = [$this->sql, $params]; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed {
        if (str_contains($this->sql, 'SELECT latitude,longitude')) return ['latitude' => '48.2', 'longitude' => (($this->db->geo++ % 2) ? '16.4' : '14.3'), 'display_name' => 'synthetic', 'precision_code' => 'address'];
        if (str_contains($this->sql, 'SELECT distance_m,duration_s,provider FROM route_distance_cache')) return ['distance_m' => 185000, 'duration_s' => 6900, 'provider' => App\Services\RouteDistanceService::PROVIDER];
        if (str_contains($this->sql, 'SELECT id, name FROM customers')) return ['id' => 1, 'name' => 'Synthetic customer'];
        throw new RuntimeException('Unerwartete Abfrage: '.$this->sql);
    }
    public function fetchColumn(int $column = 0): mixed { return str_contains($this->sql, 'WHERE id=:id AND customer_id=:customer_id AND route_cache_key=:route_cache_key') ? 42 : false; }
}
$pdo = new RemovedTollPDO();
$address = ['customer_id' => 1, 'street' => 'Teststraße 1', 'zip' => '4020', 'city' => 'Linz', 'country_code' => 'AT'];
$route = App\Services\RouteDistanceService::calculate($pdo, $address, $address, 'https://existing-router.invalid');
$check($route['distance_m'] === 185000 && $route['duration_s'] === 6900 && $route['cached'], 'Entfernung aus bestehendem Cache unverändert');
foreach (['breakdown', 'toll_network', 'toll_estimate', 'toll_vehicle'] as $key) $check(!array_key_exists($key, $route), 'Mautfeld im Ergebnis: '.$key);
// Ein noch offenes altes Formular kann Fahrzeugangaben mitsenden; sie dürfen nicht gespeichert werden.
$route['toll_vehicle'] = ['axles' => 5];
$saved = App\Services\RouteDistanceService::saveForCustomer($pdo, 1, 'Synthetische Route', $route, 1);
$check(($saved['id'] ?? 0) === 42, 'Kundenroute wird weiterhin gespeichert');
$insert = array_values(array_filter($pdo->executed, static fn($x) => str_contains($x[0], 'INSERT INTO customer_routes')));
$check(count($insert) === 1 && !str_contains($insert[0][0], 'toll_vehicle_json') && !array_key_exists(':toll_vehicle_json', $insert[0][1] ?? []), 'Fahrzeugangaben werden noch gespeichert');
$check(($insert[0][1][':distance_m'] ?? null) === 185000, 'Gespeicherte Entfernung verändert');

$controller = (string)file_get_contents($root.'/app/Http/Controller/RouteDistanceController.php');
$check(!str_contains($controller, 'Toll') && !str_contains($controller, 'vehicle'), 'Controller wertet noch Fahrzeugangaben aus');
$check(str_contains($controller, "if (!Auth::can('customers.edit')) throw new \\DomainException"), 'Live-Berechtigungsprüfung beim Speichern fehlt');

echo "OK: $checks Prüfungen – Mautrechner entfernt, Entfernungsberechnung und Kundenrouten erhalten.\n";
