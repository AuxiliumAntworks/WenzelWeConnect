<?php
declare(strict_types=1);
ob_start();require __DIR__.'/tests/route_areas_service_test.php';ob_end_clean();
$before=file_get_contents(__DIR__.'/before/app/Services/RouteDistanceService.php');
eval(str_replace('final class RouteDistanceService','final class BaselineRouteDistanceService',substr($before,5)));
$report=['method'=>'Five isolated runs per version, identical local HTTP fixture, synthetic PDO; query count excludes unchanged DDL. Network to public provider and actual DB engine excluded.','before_sha256'=>hash('sha256',$before),'after_sha256'=>hash_file('sha256',__DIR__.'/app/Services/RouteDistanceService.php'),'runs'=>[]];
foreach(['before'=>'App\\Services\\BaselineRouteDistanceService','after'=>'App\\Services\\RouteDistanceService'] as $name=>$class){
 for($i=0;$i<5;$i++){
  $db=new AreaPDO;$start=hrtime(true);$r=$class::calculate($db,$address,$address,$base);$cold=(hrtime(true)-$start)/1e6;$q=count($db->queries);$queries=$q;$stored=strlen(current($db->cache)['raw_json']);
  $start=hrtime(true);$r=$class::calculate($db,$address,$address,$base);$warm=(hrtime(true)-$start)/1e6;
  $report['runs'][]=['version'=>$name,'cold_ms'=>round($cold,2),'cached_ms'=>round($warm,2),'cold_prepared_executions'=>$queries,'cached_prepared_executions'=>count($db->queries)-$q,'raw_json_bytes'=>$stored,'distance_m'=>$r['distance_m']];
 }
}
$report['process_peak_bytes']=memory_get_peak_usage(true);file_put_contents(__DIR__.'/_manual/nachweise/maut-routen-20261028/service-performance.json',json_encode($report,JSON_PRETTY_PRINT));echo 'OK: bounded before/after benchmark completed.',PHP_EOL;
