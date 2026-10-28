<?php
declare(strict_types=1);
spl_autoload_register(static function($c){if(str_starts_with($c,'App\\')){$p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require $p;}});
$report=[];$checks=0;
$check=static function(bool $ok,string $why)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($why);};
$expected=['brussels-city'=>['BE'],'de-be-fr'=>['DE','BE','FR'],'at-si-it'=>['AT','SI','IT'],'turkey'=>['TR'],'great-britain'=>['GB']];
foreach(json_decode(file_get_contents(__DIR__.'/fixtures/route-areas/sources.json'),true) as $source){
 $p=__DIR__.'/fixtures/route-areas/'.$source['name'].'.json';$check(hash_file('sha256',$p)===$source['sha256'],'Fixture integrity');$route=json_decode(file_get_contents($p),true)['routes'][0];
 $start=hrtime(true);$result=App\Services\RouteAreas\OsrmRouteBreakdown::safe($route);$ms=(hrtime(true)-$start)/1e6;
 $check($result['status']!=='unavailable','Fixture classifies: '.$source['name']);$check(array_sum(array_column($result['countries'],'distance_m'))===(int)round($route['distance']),'Sum matches original route');
 $actual=array_values(array_filter(array_column($result['countries'],'country')));$check($actual===$expected[$source['name']],'Country sequence '.$source['name'].': '.json_encode($actual));
 if(in_array('BE',$actual,true)){$be=array_values(array_filter($result['countries'],fn($r)=>$r['country']==='BE'))[0]['distance_m'];$check(array_sum(array_column($result['belgium'],'distance_m'))===$be,'Belgian subareas equal Belgian country total');}
 $route['_weconnect_areas']=$result;$warm=hrtime(true);$cached=App\Services\RouteAreas\OsrmRouteBreakdown::safe($route);$warmMs=(hrtime(true)-$warm)/1e6;$check($cached===$result,'Versioned breakdown reused');
 $report[]=['name'=>$source['name'],'distance_m'=>$result['distance_m'],'countries'=>$result['countries'],'belgium'=>$result['belgium'],'status'=>$result['status'],'unassigned_country_m'=>$result['unassigned_country_m'],'unassigned_belgium_m'=>$result['unassigned_belgium_m'],'cold_ms'=>round($ms,2),'cached_ms'=>round($warmMs,2)];
}
echo json_encode(['checks'=>$checks,'routes'=>$report,'peak_memory_bytes'=>memory_get_peak_usage(true)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
