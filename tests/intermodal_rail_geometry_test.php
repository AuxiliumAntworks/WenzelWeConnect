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
echo "intermodal rail geometry tests passed\n";
