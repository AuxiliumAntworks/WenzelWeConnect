<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';

use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalRailGeometry as Geometry;
use App\Services\IntermodalRouteProposalService as Proposals;

function offer_setting_value(string $key, mixed $default = null): mixed { return $default; }
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

$werndorf = [46.9378,15.4683];
$batajnica = [44.8890528,20.2762483];
$line = Map::pdfRailStaticLines()['werndorf_batajnica_terminals']['path'];
check(count($line) > 4000 && Geometry::complete($line), 'Werndorf–Batajnica has detailed continuous rail geometry');
$source = json_decode(file_get_contents(__DIR__.'/../app/data/intermodal-werndorf-batajnica.sources.json'),true,512,JSON_THROW_ON_ERROR);
check($source['terminals']['from']['position'] === $werndorf && $source['terminals']['to']['position'] === $batajnica, 'Source uses the actual recorded terminal positions');
check(count($line) === $source['point_count'] && count($line) === count($source['osm_node_ids']), 'Every delivered rail point retains its source node reference');
check(hash('sha256',json_encode($line,JSON_PRESERVE_ZERO_FRACTION)) === $source['path_sha256'], 'Rail geometry matches the recorded source');
// The northernmost source point: the spatial prefilter must preserve valid
// projections close to the three-kilometre tolerance, including outside its box.
check(isset(Map::pdfRailMatchingLines(46.9417534+2.99/111,15.4741569)['werndorf_batajnica_terminals']), 'A point just inside the rail tolerance remains eligible');
check(!isset(Map::pdfRailMatchingLines(46.9417534+3.01/111,15.4741569)['werndorf_batajnica_terminals']), 'A point outside the rail tolerance remains excluded');
check(Map::pdfRailMatchingLines(-70,3) === [], 'Distant regions have no template match');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
$insert = $pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES(?,?,?,?,1)');
$insert->execute([1,'AUT * Werndorf',...$werndorf]);
$insert->execute([27,'SRB * Batajnica',...$batajnica]);
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_rail_segments VALUES(4,'Werndorf <> Batajnica',1,27,'unreviewed',1,'[]')");
$cache = sys_get_temp_dir().'/weconnect-werndorf-batajnica-test-'.bin2hex(random_bytes(5));
mkdir($cache);
$service = new Proposals($cache);
$pathMethod = new ReflectionMethod(Proposals::class,'cachePath');
$unexpected = static function(): array { throw new RuntimeException('Known Werndorf–Batajnica must not contact an external provider'); };
try {
    $started = microtime(true);
    foreach ([[1,27,$werndorf,$batajnica],[27,1,$batajnica,$werndorf]] as [$fromId,$toId,$from,$to]) {
        file_put_contents($pathMethod->invoke($service,$from,$to,'auto'),json_encode(['ts'=>time(),'error'=>'Overpass ist derzeit nicht erreichbar oder ausgelastet.']));
        $result = $service->resolve($pdo,$fromId,$toId,excludeId:4,transport:$unexpected,network:$unexpected);
        check($result['source'] === 'template' && count($result['coords']) > 4000, 'Both directions resolve locally despite a fresh provider error cache');
        check(Geometry::complete($result['coords']), 'Both proposed directions are continuous');
        check($result['metrics']['from_m'] < 300 && $result['metrics']['to_m'] < 300, 'Both actual terminals connect to rail within 300 m');
        check($result['terminal_positions']['from']['terminal'] === $from && $result['terminal_positions']['to']['terminal'] === $to, 'Displayed terminal coordinates remain unchanged in either direction');
        check(str_contains($result['source_note'],'noch zu prüfen'), 'Network geometry is not treated as a confirmed freight itinerary');
    }
    check(microtime(true)-$started < 2, 'Long connection returns quickly from local geometry');
    check($pdo->query('SELECT status FROM offer_intermodal_rail_segments WHERE id=4')->fetchColumn() === 'unreviewed', 'Existing section status is preserved');
    check($pdo->query('SELECT latitude,longitude FROM offer_intermodal_terminals WHERE id=1')->fetch(PDO::FETCH_NUM) === $werndorf, 'Proposal does not move the Werndorf terminal');
    check($pdo->query('SELECT latitude,longitude FROM offer_intermodal_terminals WHERE id=27')->fetch(PDO::FETCH_NUM) === $batajnica, 'Proposal does not move the Batajnica terminal');
} finally {
    foreach (glob($cache.'/*') ?: [] as $file) { unlink($file); }
    rmdir($cache);
}
echo "intermodal Werndorf–Batajnica tests passed\n";
