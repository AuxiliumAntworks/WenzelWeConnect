<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';

use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalRailGeometry as Geometry;
use App\Services\IntermodalRouteProposalService as Proposals;

function offer_setting_value(string $key, mixed $default = null): mixed { return $default; }
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

$wola = [51.5792461,19.0074081];
$poznan = [52.3707231,16.9818773]; // User-updated terminal; do not replace with the old GPS.
$lines = Map::pdfRailStaticLines();
$line = $lines['wola_poznan_terminals']['path'];
check(count($line) > 2000 && Geometry::complete($line), 'Wola–Poznań is detailed and continuous');
$source = json_decode(file_get_contents(__DIR__.'/../app/data/intermodal-wola-poznan.sources.json'),true,512,JSON_THROW_ON_ERROR);
check($source['terminals']['to']['position'] === $poznan, 'Source record uses the latest Poznań coordinates');
check(count($line) === $source['point_count'] && count($line) === count($source['osm_node_ids']), 'All track points retain their OSM references');
check(hash('sha256',json_encode($line,JSON_PRESERVE_ZERO_FRACTION)) === $source['path_sha256'], 'Delivered rail path matches the recorded source');
$incoming = Map::pdfRailStaticRoute(48.181337,16.467182,...$wola);
$outgoing = Map::pdfRailStaticRoute(...$wola,...$poznan);
check(Map::haversineKm(...$incoming[count($incoming)-1],...$outgoing[0]) < 0.001, 'Resolved adjacent sections share the actual Wola rail junction');
$wolaMatch = Map::pdfRailMatchingLines(...$wola)['wola_poznan_terminals'];
check($wolaMatch['position'] === 0, 'Recorded terminal retains the shared rail endpoint');
$otherPosition = $line[30];
$otherMatch = Map::pdfRailMatchingLines(...$otherPosition)['wola_poznan_terminals'];
check($otherMatch['position'] > 1 && $otherMatch['distanceKm'] < 0.001, 'A changed terminal position is projected normally, not forced to the old junction');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
$insert = $pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES(?,?,?,?,1)');
$insert->execute([12, 'POL * Zduńska Wola', ...$wola]);
$insert->execute([11, 'POL * Poznań', ...$poznan]);
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_rail_segments VALUES(6,'Wola <> Poznan',12,11,'unreviewed',1,'[]')");
$cache = sys_get_temp_dir().'/weconnect-wola-poznan-test-'.bin2hex(random_bytes(5));
mkdir($cache);
$service = new Proposals($cache);
$pathMethod = new ReflectionMethod(Proposals::class, 'cachePath');
$unexpected = static function(): array { throw new RuntimeException('Wola–Poznań must work without a kartendienst request'); };
try {
    $started = microtime(true);
    foreach ([[12,11,$wola,$poznan],[11,12,$poznan,$wola]] as [$fromId,$toId,$from,$to]) {
        // Reproduce the user's still-fresh error: a local repair must be usable
        // immediately, without waiting for the provider's two-minute retry.
        $path = $pathMethod->invoke($service,$from,$to,'auto');
        file_put_contents($path,json_encode(['ts'=>time(),'error'=>'Overpass ist derzeit nicht erreichbar oder ausgelastet.']));
        $result = $service->resolve($pdo,$fromId,$toId,excludeId:6,transport:$unexpected,network:$unexpected);
        check($result['source'] === 'template' && count($result['coords']) > 2000, 'Both directions resolve locally despite a provider failure cache');
        check(Geometry::complete($result['coords']), 'Both directions are continuous');
        check($result['metrics']['from_m'] < 100 && $result['metrics']['to_m'] < 100, 'Proposal uses the actual terminals within 300 m of the rail');
        check($result['terminal_positions']['from']['terminal'] === $from && $result['terminal_positions']['to']['terminal'] === $to, 'Original terminal positions are visible in either direction');
        check(str_contains($result['source_note'],'noch zu prüfen'), 'Network geometry does not imply a confirmed freight itinerary');
    }
    check(microtime(true)-$started < 2, 'Long Wola–Poznań proposal returns quickly without network');
    check($pdo->query('SELECT status FROM offer_intermodal_rail_segments WHERE id=6')->fetchColumn() === 'unreviewed', 'Existing status is not changed by the proposal');
} finally {
    foreach (glob($cache.'/*') ?: [] as $file) { unlink($file); }
    rmdir($cache);
}
echo "intermodal Wola–Poznań tests passed\n";
