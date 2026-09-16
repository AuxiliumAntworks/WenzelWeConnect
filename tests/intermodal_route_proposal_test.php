<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
use App\Services\IntermodalRouteProposalService as Proposals;
use App\Services\IntermodalConnectionService as Catalog;
function offer_setting_value(string $key,mixed $default=null): mixed { return $default; }
function check(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES(1,'A',55,1,1),(2,'B',55.2,1.3,1)");
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
$coords=[];for($i=0;$i<=100;$i++){$coords[]=[55+$i*.002,1+$i*.003];}
$coords=json_decode(json_encode($coords),true);
$insert=$pdo->prepare('INSERT INTO offer_intermodal_rail_segments VALUES(?,?,?,?,?,?,?)');
$insert->execute([1,'Funktional',1,2,'functional',1,json_encode($coords)]);
$insert->execute([2,'Reviewed <name>',1,2,'verified',1,json_encode($coords)]);
$cache=sys_get_temp_dir().'/weconnect-proposal-'.bin2hex(random_bytes(5));
$service=new Proposals($cache);
$unexpected=static function():array{throw new RuntimeException('Unexpected external call');};
try {
    $result=$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);
    check($result['source']==='catalog' && str_contains($result['label'],'Reviewed <name>'),'Prefer reviewed local section');
    check($result['coords']===$coords,'Keep original rail nodes');
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=55.012 WHERE id=1');
    $near=$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);
    check($near['coords']===$coords && $near['terminal_positions']['from']['rail']===$coords[0],'Nearby terminal uses the actual railway endpoint without a connector');
    check($near['terminal_positions']['from']['terminal']===[55.012,1.0] && $near['terminal_positions']['from']['approximated'],'Original position and approximation are visible');
    check($near['metrics']['from_m']>1300 && $near['metrics']['from_m']<1400,'Actual offset is retained instead of hidden by a straight line');
    check((float)$pdo->query('SELECT latitude FROM offer_intermodal_terminals WHERE id=1')->fetchColumn()===55.012,'Proposal does not change the terminal street position');
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=55 WHERE id=1');
    $result=$service->resolve($pdo,1,2,excludeId:2,transport:$unexpected,network:$unexpected);
    check(str_contains($result['label'],'Funktional'),'Exclude the section being edited');
    $result=$service->resolve($pdo,2,1,transport:$unexpected,network:$unexpected);
    check($result['coords']===array_reverse($coords) && str_contains($result['label'],'Gegenrichtung'),'Reuse reverse geometry as an unreviewed proposal');
    $pdo->exec("UPDATE offer_intermodal_rail_segments SET status='unreviewed'");
    $calls=0;$now=0.0;
    $router=static function($url,$seconds)use(&$calls,&$now):array{$calls++;check($seconds===4,'Automatic router reserves time for fallback');$now+=4;return ['ok'=>false,'message'=>'Router offline'];};
    $network=static function($from,$to,$seconds)use($coords,&$calls,&$now):array{$calls++;check($seconds<=6,'Fallback shares ten-second deadline');$now+=5;return $coords;};
    $clock=static function()use(&$now):float{return $now;};
    $result=$service->resolve($pdo,1,2,transport:$router,network:$network,clock:$clock);
    check($result['source']==='network' && $calls===2,'Router failure falls back to network');
    $result=$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);
    check($result['source']==='network' && $result['cache_hit'],'Successful external proposal cached');
    $pdo->exec("UPDATE offer_intermodal_rail_segments SET status='functional' WHERE id=1");
    $result=$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);
    check($result['source']==='catalog','Current catalog decision precedes external cache');
    // Stale terminal positions invalidate reuse and cache keys.
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=56 WHERE id=1');
    $now=0.0;$calls=0;
    $slow=static function()use(&$now,&$calls):array{$now=17;$calls++;return ['ok'=>false,'message'=>'Timeout'];};
    try {$service->resolve($pdo,1,2,transport:$slow,network:$unexpected,clock:$clock);throw new RuntimeException('Expected failure');}
    catch(DomainException $error){check(str_contains($error->getMessage(),'Kein passender'),'Exhausted deadline has actionable result');}
    check($calls===1,'No external retry after deadline');
    // Ein nicht erreichbarer Overpass-Dienst wird als solcher gemeldet, nicht als „keine Strecke".
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=55 WHERE id=1');
    $networkCalls=0;
    $unreachable=static function($from,$to,$seconds)use(&$networkCalls):array{$networkCalls++;\App\Services\IntermodalMapService::$overpassUnreachable=true;return [];};
    try {$service->resolve($pdo,1,2,source:'network',transport:$unexpected,network:$unreachable);throw new RuntimeException('Expected failure');}
    catch(DomainException $error){check(str_contains($error->getMessage(),'Overpass') && !str_contains($error->getMessage(),'Terminalpositionen prüfen'),'Overpass-Ausfall klar benannt, kein irreführender Terminalhinweis');}
    try {$service->resolve($pdo,1,2,source:'network',network:$unexpected);throw new RuntimeException('Expected cached failure');}
    catch(DomainException $error){check(str_contains($error->getMessage(),'zwei Minuten'),'Repeated failed search returns promptly with a retry interval');}
    check($networkCalls===1,'Repeated failure does not hammer the external provider');
    $pathMethod=new ReflectionMethod(Proposals::class,'cachePath');
    $networkPath=$pathMethod->invoke($service,[55.0,1.0],[55.2,1.3],'network');
    $failed=json_decode(file_get_contents($networkPath),true);$failed['ts']=time()-121;file_put_contents($networkPath,json_encode($failed));
    $fresh=$service->resolve($pdo,1,2,source:'network',network:static fn()=>$coords);
    check(!$fresh['cache_hit'],'Expired failure permits a fresh search');
    check($service->resolve($pdo,1,2,source:'network',network:$unexpected)['cache_hit'],'Comparison searches also reuse cached successes');
    $pdo->exec("UPDATE offer_intermodal_rail_segments SET status='unreviewed'");
    $autoPath=$pathMethod->invoke($service,[55.0,1.0],[55.2,1.3],'auto');
    file_put_contents($autoPath,json_encode(['ts'=>time(),'error'=>'Concurrent automatic search failed']));
    check($service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected)['cache_hit'],'Successful comparison wins over a concurrent automatic failure');
    // A valid JSON prefix followed by excessive whitespace must be ignored as
    // a whole file, without decoding or trusting a truncated cache entry.
    file_put_contents($networkPath,file_get_contents($networkPath).str_repeat(' ',5_000_001));
    $fresh=$service->resolve($pdo,1,2,source:'network',network:static fn()=>$coords);
    check(!$fresh['cache_hit'],'Oversized cache is ignored and replaced by a fresh result');
    unlink($autoPath);unlink($networkPath);
    $concurrentNetwork=static function()use($service,$pdo,$coords):array {
        $service->resolve($pdo,1,2,source:'network',network:static fn()=>$coords);
        return [];
    };
    $concurrent=$service->resolve($pdo,1,2,network:$concurrentNetwork);
    check($concurrent['cache_hit'] && $concurrent['coords']===$coords,'Comparison finishing during automatic failure is returned immediately');
    check(!is_file($autoPath),'Automatic failure does not overwrite the independent successful comparison cache');
    $lockPath=$pathMethod->invoke($service,[55.0,1.0],[55.2,1.3],'router').'.lock';
    $lock=fopen($lockPath,'c');flock($lock,LOCK_EX);
    try {
        try {$service->resolve($pdo,1,2,source:'router',transport:$unexpected);throw new RuntimeException('Expected lock');}
        catch(DomainException $error){check(str_contains($error->getMessage(),'bereits ermittelt'),'Concurrent duplicate does not block or start another request');}
    } finally { flock($lock,LOCK_UN);fclose($lock); }
    $pdo->exec('UPDATE offer_intermodal_terminals SET is_active=0 WHERE id=1');
    try {$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);throw new RuntimeException('Inactive accepted');}
    catch(DomainException $error){check(str_contains($error->getMessage(),'aktive Terminals'),'Inactive terminals rejected before requests');}
    // Real Wels-Wiencont template is immediately available with no provider request.
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.1891556,longitude=14.074315,is_active=1 WHERE id=1');
    $pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.181337,longitude=16.467182 WHERE id=2');
    $result=$service->resolve($pdo,1,2,transport:$unexpected,network:$unexpected);
    check($result['source']==='template' && count($result['coords'])>5000,'Actual Wels-Wiencont fast path');
    check($result['metrics']['from_m']<200 && $result['metrics']['to_m']<200,'Actual terminal offsets returned');
} finally { foreach(glob($cache.'/*') ?: [] as $file){unlink($file);}if(is_dir($cache)){rmdir($cache);} }
echo "intermodal route proposal tests passed\n";
