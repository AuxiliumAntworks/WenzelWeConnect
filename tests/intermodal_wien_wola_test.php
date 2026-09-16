<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';

use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalRailGeometry as Geometry;
use App\Services\IntermodalRouteProposalService as Proposals;

function offer_setting_value(string $key, mixed $default = null): mixed { return $default; }
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

$wien = [48.181337,16.467182];
$wola = [51.5792461,19.0074081];
$lines = Map::pdfRailStaticLines();
$line = $lines['wien_wola_terminals']['path'];
check(count($line) > 6000 && Geometry::complete($line), 'Wien–Wola has continuous detailed geometry');
check($line[0] === end($lines['wels_wien_terminals']['path']), 'Both Wien connections share the same actual terminal track node');
$source = json_decode(file_get_contents(__DIR__.'/../app/data/intermodal-wien-wola.sources.json'),true,512,JSON_THROW_ON_ERROR);
check(count($line) === $source['point_count'] && count($line) === count($source['osm_node_ids']), 'Every rail point retains an OSM node reference');
check(hash('sha256', json_encode($line, JSON_PRESERVE_ZERO_FRACTION)) === $source['path_sha256'], 'Delivered geometry matches the sourced path');
check(Map::pdfRailStaticRoute(48.1369980,16.3687256,...$wola) === [], 'Wrong Wien-Sued position is not silently treated as Wiencont');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
$insert = $pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES(?,?,?,?,1)');
$insert->execute([2, 'AUT * Wien', ...$wien]);
$insert->execute([12, 'POL * Zduńska Wola', ...$wola]);
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_rail_segments VALUES(5,'Wien <> Wola',2,12,'unreviewed',1,'[]')");
$cache = sys_get_temp_dir().'/weconnect-wien-wola-test-'.bin2hex(random_bytes(5));
mkdir($cache);
$service = new Proposals($cache);
$pathMethod = new ReflectionMethod(Proposals::class, 'cachePath');
$unexpected = static function(): array { throw new RuntimeException('Wien–Wola must work without a kartendienst request'); };
try {
    $started = microtime(true);
    foreach ([[2,12,$wien,$wola],[12,2,$wola,$wien]] as [$fromId,$toId,$from,$to]) {
        // Reproduce the user's still-fresh error: a local repair must be usable
        // immediately, without waiting for the provider's two-minute retry.
        $path = $pathMethod->invoke($service,$from,$to,'auto');
        file_put_contents($path,json_encode(['ts'=>time(),'error'=>'Overpass ist derzeit nicht erreichbar oder ausgelastet.']));
        $result = $service->resolve($pdo,$fromId,$toId,excludeId:5,transport:$unexpected,network:$unexpected);
        check($result['source'] === 'template' && count($result['coords']) > 6000, 'Both directions resolve locally despite a provider failure cache');
        check(Geometry::complete($result['coords']), 'Both directions are continuous');
        check($result['metrics']['from_m'] < 300 && $result['metrics']['to_m'] < 300, 'Proposal uses the actual terminals within 300 m of the rail');
        check($result['terminal_positions']['from']['terminal'] === $from && $result['terminal_positions']['to']['terminal'] === $to, 'Original terminal positions are visible in either direction');
        check(str_contains($result['source_note'],'noch zu prüfen'), 'Network geometry does not imply a confirmed freight itinerary');
    }
    check(microtime(true)-$started < 2, 'Long Wien–Wola proposal returns quickly without network');
    check($pdo->query('SELECT status FROM offer_intermodal_rail_segments WHERE id=5')->fetchColumn() === 'unreviewed', 'Existing status is not changed by the proposal');
} finally {
    foreach (glob($cache.'/*') ?: [] as $file) { unlink($file); }
    rmdir($cache);
}
echo "intermodal Wien–Wola tests passed\n";
