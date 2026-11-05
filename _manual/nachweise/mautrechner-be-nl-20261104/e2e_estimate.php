<?php
declare(strict_types=1);
$root=$argv[1]; require $root.'/vendor/autoload.php';
$data=json_decode(file_get_contents($root.'/tests/fixtures/route-areas/'.$argv[2].'.json'),true);
$route=$data['routes'][0];
$t0=hrtime(true); $m0=memory_get_peak_usage();
$breakdown=App\Services\RouteAreas\OsrmRouteBreakdown::safe($route);
$t1=hrtime(true);
$network=App\Services\TollNetwork\RouteAnalysis::safe($route,'2026-11-12');
$t2=hrtime(true);
$manifest=json_decode(file_get_contents($root.'/data/toll-tariffs/manifest.json'),true);
$loader=fn($id)=>['data'=>json_decode(file_get_contents($root.'/data/toll-tariffs/versions/'.$manifest['sources'][$id]['file']),true),'origin'=>'bundle'];
$est=App\Services\Toll\RouteTollEstimate::estimate($network,$breakdown,['travel_date'=>'2026-11-12','combination_weight_t'=>'40','euro_class'=>'6','co2_class'=>'1'],new App\Services\Toll\KilometreTariffs($loader));
$t3=hrtime(true);
printf("route %.1f km, network %s, estimate %s, total %.2f € (min %.2f), open %d\n",$route['distance']/1000,$network['status'],$est['status'],$est['total_cents']/100,$est['minimum_cents']/100,$est['open_count']);
foreach($est['rows'] as $r) printf("  %-35s %-11s %9.3f km  %s %s\n",$r['label'],$r['status'],($r['charged_m']??$r['distance_m'])/1000,isset($r['amount_cents'])?number_format($r['amount_cents']/100,2,',','.').' €':'',$r['reason']??'');
printf("Laufzeit: breakdown %.0f ms, network %.0f ms, estimate %.2f ms; Peak %.1f MB\n",($t1-$t0)/1e6,($t2-$t1)/1e6,($t3-$t2)/1e6,memory_get_peak_usage()/1048576);
file_put_contents($argv[3],json_encode(['ok'=>true,'distance_km'=>round($route['distance']/1000,1),'distance_m'=>(int)$route['distance'],'duration_s'=>(int)$route['duration'],'provider'=>'OSRM / OpenStreetMap','breakdown'=>$breakdown,'toll_network'=>$network,'toll_estimate'=>$est,'warnings'=>[]],JSON_UNESCAPED_UNICODE));
