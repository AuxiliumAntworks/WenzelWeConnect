<?php
declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';

use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalRailGeometry as Geometry;
use App\Services\IntermodalRouteProposalService as Proposals;

function offer_setting_value(string $key, mixed $default = null): mixed { return $default; }
function check(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}

// Actual public terminal positions read from the production terminal catalog.
$duisburg = [51.3912883, 6.7316708];
$wels = [48.1891556, 14.0743150];
$line = Map::pdfRailStaticLines()['duisburg_wels_terminals'];
check(count($line['path']) > 12000 && Geometry::complete($line['path']), 'Duisburg template has real detail across the former 88/110/70 km gaps');
check(str_contains($line['stations'][0], 'Terminal') && str_contains(end($line['stations']), 'Terminal'), 'Template identifies the terminal endpoints');
foreach (array_slice($line['path'], 1) as $i => $point) {
    check(Map::haversineKm(...$line['path'][$i], ...$point) < 2, 'No long placeholder chord remains');
}
$source = json_decode(file_get_contents(__DIR__.'/../app/data/intermodal-duisburg-wels.sources.json'), true, 512, JSON_THROW_ON_ERROR);
check($source['point_count'] === count($line['path']), 'Source record matches the delivered geometry');
foreach ($source['parts'] as $part) {
    check(count($part['path']) === count($part['node_ids']) && count($part['way_ids']) > 0, 'Added track points retain their OSM node and way provenance');
}
check(array_slice($line['path'], 0, count($source['parts']['duisburg_approach']['path'])) === $source['parts']['duisburg_approach']['path'], 'Actual Duisburg approach is retained');
check(array_slice($line['path'], -count($source['parts']['nuernberg_wels']['path'])) === $source['parts']['nuernberg_wels']['path'], 'Actual connected Nürnberg–Wels track is retained');
$stationLine = Map::pdfRailStaticLines()['duisburg_wels']['path'];
check(Geometry::complete($stationLine) && end($stationLine) === [48.151518,14.021093], 'Station-based template retains its shared Wels junction');
$graz = Map::pdfRailStaticLines()['graz_wels']['path'][0];
check(Geometry::complete(Map::pdfRailStaticRoute(...$stationLine[0],...$graz)), 'Existing Duisburg–Graz local template combination remains available');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
$insert = $pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES(?,?,?,?,1)');
$insert->execute([3, 'DEU * Duisburg', ...$duisburg]);
$insert->execute([10, 'AUT * Wels', ...$wels]);
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_rail_segments VALUES(2,'Duisburg <> Wels',3,10,'unreviewed',1,'[]')");
$cache = sys_get_temp_dir().'/weconnect-duisburg-test-'.bin2hex(random_bytes(5));
mkdir($cache);
$service = new Proposals($cache);
$pathMethod = new ReflectionMethod(Proposals::class, 'cachePath');
$unexpected = static function(): array { throw new RuntimeException('Duisburg–Wels must work without a kartendienst request'); };
try {
    $started = microtime(true);
    foreach ([[3,10,$duisburg,$wels],[10,3,$wels,$duisburg]] as [$fromId,$toId,$from,$to]) {
        // Reproduce the user's still-fresh error: a local repair must be usable
        // immediately, without waiting for the provider's two-minute retry.
        $path = $pathMethod->invoke($service,$from,$to,'auto');
        file_put_contents($path,json_encode(['ts'=>time(),'error'=>'Overpass ist derzeit nicht erreichbar oder ausgelastet.']));
        $result = $service->resolve($pdo,$fromId,$toId,excludeId:2,transport:$unexpected,network:$unexpected);
        check($result['source'] === 'template' && count($result['coords']) > 12000, 'Both directions resolve locally despite a provider failure cache');
        check(Geometry::complete($result['coords']), 'Both directions are continuous');
        check($result['metrics']['from_m'] < 300 && $result['metrics']['to_m'] < 300, 'Proposal uses the actual terminals within 300 m of the rail');
        check($result['terminal_positions']['from']['terminal'] === $from && $result['terminal_positions']['to']['terminal'] === $to, 'Original terminal positions are visible in either direction');
        check(str_contains($result['source_note'],'noch zu prüfen'), 'Network geometry does not imply a confirmed freight itinerary');
    }
    check(microtime(true)-$started < 2, 'Long Duisburg–Wels proposal returns quickly without network');
    check($pdo->query('SELECT status FROM offer_intermodal_rail_segments WHERE id=2')->fetchColumn() === 'unreviewed', 'Existing status is not changed by the proposal');
} finally {
    foreach (glob($cache.'/*') ?: [] as $file) { unlink($file); }
    rmdir($cache);
}
echo "intermodal Duisburg–Wels tests passed\n";
