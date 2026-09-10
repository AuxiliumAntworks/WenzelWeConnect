<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\IntermodalRailGeometry as Geometry;
use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalConnectionService as Catalog;
function railAssert(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
$broken=[[47.411434,15.274924],[47.5461,14.6636],[48.29,14.2923]];
$gaps=Geometry::gaps($broken);railAssert(count($gaps)===2 && $gaps[1]['km']>87,'Real 48/87 km missing geometry must be detected');
try{Geometry::requireComplete($broken);throw new LogicException('Gap accepted');}catch(DomainException $expected){railAssert(str_contains($expected->getMessage(),'87,2'),'Largest gap explained');}
try{Geometry::requireComplete([]);throw new LogicException('Empty accepted');}catch(DomainException $expected){railAssert(str_contains($expected->getMessage(),'kein durchgehender Gleisverlauf') && !str_contains($expected->getMessage(),'0 Lücke'),'Empty result reads as no line, not zero gaps');}
railAssert(!Geometry::complete([[48,14],null,[48.01,14.01]]),'Null geometry is a break');
railAssert(!Geometry::complete([[48,14],[999,14]]),'Invalid geographic point rejected');
$templates=Catalog::templates();$graz=$templates['graz_wels']['path'];
railAssert(count($graz)>6000 && Geometry::complete($graz),'Corrected Austrian template is detailed and continuous');
$from=$graz[0];$to=$graz[count($graz)-1];
$route=Map::pdfRailStaticRoute($from[0],$from[1],$to[0],$to[1]);
railAssert(count($route)>6000 && Geometry::complete($route),'Actual Graz-Wels proposal no longer contains straight gap chords');
$reverse=Map::pdfRailStaticRoute($to[0],$to[1],$from[0],$from[1]);
railAssert(count($reverse)>6000 && Geometry::complete($reverse),'Reverse route complete');
railAssert(Map::haversineKm($reverse[0][0],$reverse[0][1],$to[0],$to[1])<0.01,'Reverse begins at requested terminal');
$railSnapshot=['rail_connection'=>['terminals'=>[[],[]],'segments'=>[['coords'=>$broken]]]];
railAssert(!Map::hasFixedRailRoute($railSnapshot),'Old broken snapshots cannot masquerade as a complete route');
$old=sha1(sprintf('%.5F,%.5F-%.5F,%.5F',$from[0],$from[1],$to[0],$to[1]));
railAssert(basename(Map::pdfRailRouteCachePath($from[0],$from[1],$to[0],$to[1]))!==$old.'.json','Old incomplete rail caches invalidated by version');
// A source way with a missing point must not invent an edge across that omission.
$graph=[['type'=>'way','geometry'=>[['lat'=>48,'lon'=>14],null,['lat'=>48.01,'lon'=>14.01]]]];
railAssert(Map::pdfRailGraphShortestPath($graph,48,14,48.01,14.01)===[],'No graph edge across missing OSM geometry');
$crossing=[
 ['type'=>'way','nodes'=>[1,2],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48.005,'lon'=>14.005]]],
 ['type'=>'way','nodes'=>[3,4],'geometry'=>[['lat'=>48.005,'lon'=>14.005],['lat'=>48.01,'lon'=>14.01]]],
];
railAssert(Map::pdfRailGraphShortestPath($crossing,48,14,48.01,14.01)===[],'Crossing tracks without shared OSM node must not create a junction');
$crossingWithoutIds=array_map(static function(array $way):array{unset($way['nodes']);return $way;},$crossing);
railAssert(Map::pdfRailGraphShortestPath($crossingWithoutIds,48,14,48.01,14.01)===[],'Ways without OSM node IDs cannot create a junction from equal coordinates');
// Wels production position; Wiencont corrected to the operator GPS (migration 315).
$wels=[48.1891556,14.0743150];$wien=[48.181337,16.467182];
$started=microtime(true);
foreach ([[$wels,$wien],[$wien,$wels]] as [$a,$b]) {
    $actual=Map::pdfRailRouteGeometry(...array_merge($a,$b));
    railAssert(count($actual)>5000 && Geometry::complete($actual),'Wels-Wien terminals have a full local route in both directions');
    railAssert(Map::haversineKm(...array_merge($actual[0],$a))<0.2 && Map::haversineKm(...array_merge($actual[count($actual)-1],$b))<0.2,'Proposal connects stored terminal positions');
}
railAssert(microtime(true)-$started<2,'Known Wels-Wien route returns locally without an external request');
// A slow first fetch consumes the shared deadline; no second network request follows.
$now=100.0;$calls=[];
$fetch=static function(array $polygon,bool $main,int $budget)use(&$now,&$calls):array{$calls[]=$budget;$now+=9;return [];};
railAssert(Map::pdfRailRoutePath(48,14,48.2,15,$fetch,static function()use(&$now):float{return $now;})===[],'Slow network has no invented fallback route');
railAssert($calls===[4000],'No retry after total deadline');
$now=100.0;$calls=[];
$fetch=static function(array $polygon,bool $main,int $budget)use(&$now,&$calls):array{$calls[]=$budget;$now+=3;return [];};
Map::pdfRailRoutePath(48,14,48.2,15,$fetch,static function()use(&$now):float{return $now;});
railAssert($calls===[4000,5000],'Fallback receives only remaining total budget');
// Bewusste Admin-Vorschlagssuche: höhere Luftlinien-Obergrenze, größeres erstes
// Zeitfenster und anpassbare Graph-Caps; das kurze PDF-Standardverhalten bleibt.
$now=0.0;$calls=[];
$slowFetch=static function(array $poly,bool $main,int $budget)use(&$calls,&$now):array{$calls[]=$budget;$now+=0.5;return [];};
$fakeClock=static function()use(&$now):float{return $now;};
railAssert(Map::pdfRailRoutePath(45,10,52,18,$slowFetch,$fakeClock)===[] && $calls===[],'Standardbudget bricht über 700 km Luftlinie ohne Abfrage ab');
$now=0.0;$calls=[];
Map::pdfRailRoutePath(45,10,52,18,$slowFetch,$fakeClock,['total_seconds'=>28.0,'max_direct_km'=>1200.0,'first_call_ms'=>14000]);
railAssert($calls[0]===14000,'Großzügiges Budget erlaubt ein längeres erstes Overpass-Zeitfenster');
railAssert(count($calls)===2,'Nach erfolgloser erster Stufe folgt die schmale Fallback-Abfrage');
$oneWay=[['type'=>'way','nodes'=>[1,2,3],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48.002,'lon'=>14.002],['lat'=>48.004,'lon'=>14.004]]]];
railAssert(Map::pdfRailGraphShortestPath($oneWay,48,14,48.004,14.004)!==[],'Kleiner Graph wird normal aufgelöst');
railAssert(Map::pdfRailGraphShortestPath($oneWay,48,14,48.004,14.004,['max_elements'=>0])===[],'Angepasster max_elements-Cap wird respektiert');
// Terminal beside a sparse rail way: project onto the actual edge, never
// fabricate a connector and never depend on the distance to an OSM node.
$offRail=[['type'=>'way','nodes'=>[10,11,12],'geometry'=>[['lat'=>48.05,'lon'=>14.0],['lat'=>48.06,'lon'=>14.02],['lat'=>48.07,'lon'=>14.04]]]];
railAssert(Map::pdfRailGraphShortestPath($offRail,48.0,14.0,48.07,14.04)===[],'Terminals beyond 3 km cannot be approximated automatically');
railAssert(Map::pdfRailGraphShortestPath($offRail,48.0,14.0,48.07,14.04,['snap_km'=>8.0])===[],'Caller cannot widen the hard 3 km boundary');
$near=Map::pdfRailGraphShortestPath($offRail,48.03,14.0,48.07,14.04);
railAssert($near!==[] && $near[0]===[48.05,14.0],'Off-track terminal uses the actual rail endpoint without an invented connector');
railAssert(Geometry::complete($near),'Actual nearby rail geometry remains complete');
$sparse=[['type'=>'way','nodes'=>[20,21],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48,'lon'=>14.2]]]];
$projected=Map::pdfRailGraphShortestPath($sparse,48.001,14.08,48.001,14.12);
railAssert(count($projected)===2 && abs($projected[0][0]-48)<1e-9 && abs($projected[0][1]-14.08)<1e-9 && abs($projected[1][1]-14.12)<1e-9,'Sparse edge snapped at both projections without a detour to its distant nodes');
railAssert(Map::pdfRailGraphShortestPath($oneWay,NAN,14,48.004,14.004)===[],'Invalid terminal coordinates rejected before projection');
railAssert(Map::pdfRailRoutePath(INF,14,48.004,14.004,static function():array{throw new RuntimeException('Invalid coordinates must not trigger a request');})===[],'Invalid route coordinates rejected without an external request');
$now=0.0;$cpuClock=static function()use(&$now):float{$now+=0.01;return $now;};
railAssert(Map::pdfRailGraphShortestPath($oneWay,48,14,48.004,14.004,['clock'=>$cpuClock,'deadline'=>0.025])===[],'Graph processing obeys the shared CPU deadline');
$beforeLimit=ini_get('memory_limit');
if(@ini_set('memory_limit','256M')!==false){
    Map::raiseMemoryLimit(64*1024*1024);
    railAssert(ini_get('memory_limit')==='256M','raiseMemoryLimit senkt ein bestehendes höheres Limit nicht');
    Map::raiseMemoryLimit(700*1024*1024);
    railAssert((int)ini_get('memory_limit')===700*1024*1024,'raiseMemoryLimit hebt ein niedrigeres Limit an');
    @ini_set('memory_limit',(string)$beforeLimit);
}
$cache=Map::pdfRailRouteCachePath(-70,3,-70,4);$previous=is_file($cache)?file_get_contents($cache):null;
try{
    file_put_contents($cache,json_encode(['ts'=>time(),'coords'=>[]]));
    $started=microtime(true);railAssert(Map::pdfRailRouteGeometry(-70,3,-70,4)===[],'Recent negative result retained');
    railAssert(microtime(true)-$started<1,'Repeated unsuccessful searches avoid the external service');
}finally{if($previous===null)unlink($cache);else file_put_contents($cache,$previous);}
// Nearest terminal track is a disconnected siding; a connected track 222 m away remains a candidate.
$parallel=[
 ['type'=>'way','nodes'=>[1,2],'tags'=>['railway'=>'rail','service'=>'siding'],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48.0001,'lon'=>14]]],
 ['type'=>'way','nodes'=>[3,4,5],'tags'=>['railway'=>'rail'],'geometry'=>[['lat'=>48.002,'lon'=>14],['lat'=>48.01,'lon'=>14.01],['lat'=>48.02,'lon'=>14.02]]],
];
$found=Map::pdfRailGraphShortestPath($parallel,48,14,48.02,14.02);
railAssert($found[0]===[48.002,14.0] && count($found)===3,'Connected parallel track found without inventing a terminal connector');
$yard=[
 ['type'=>'way','nodes'=>[10,11,12],'tags'=>['railway'=>'rail','service'=>'yard'],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48.001,'lon'=>14.02],['lat'=>48,'lon'=>14.04]]],
 ['type'=>'way','nodes'=>[10,13,12],'tags'=>['railway'=>'rail','usage'=>'main'],'geometry'=>[['lat'=>48,'lon'=>14],['lat'=>48.01,'lon'=>14.02],['lat'=>48,'lon'=>14.04]]],
];
$found=Map::pdfRailGraphShortestPath($yard,48,14,48,14.04);
railAssert(in_array([48.01,14.02],$found,true),'Through route preferred over shorter yard shortcut');
railAssert(!Geometry::complete([[48,14],[NAN,14.01]]),'Non-finite geometry rejected');
echo "intermodal rail geometry tests passed\n";
