<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function selected(mixed $a,mixed $b): string{return (string)$a===(string)$b?' selected':'';}
function offer_setting_value(string $key,mixed $default=null): mixed{return $key==='intermodal_rail_router_url'?'https://rail.test/eu':$default;}
function page_start(...$args): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif}body{padding:20px}main{max-width:1250px;margin:auto}</style></head><body class="wc-design-system"><main>'; }
function page_end(): void{echo '</main></body></html>';}
function alert_saved(): void{}
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$terminals=[];foreach([[1,'Güterterminal Süd',48,14],[2,'Terminal Mitte',48.1,14.1],[3,'Terminal Nord',48.2,14.2]] as [$id,$name,$lat,$lng])$terminals[]=['id'=>$id,'name'=>$name,'street'=>'Gleisstraße 1','zip'=>'1000','city'=>'Ort','country_code'=>'AT','latitude'=>$lat,'longitude'=>$lng,'notes'=>'','is_active'=>1];
$stations=array_map(fn($t)=>App\Services\IntermodalOfferService::stationFromTerminal($t,'road_to_rail'),$terminals);
$coordsA=[[48,14],[48.04,14.02],[48.1,14.1]];$coordsB=[[48.1,14.1],[48.13,14.18],[48.2,14.2]];
function denseRailFixture(array $points): array { $out=[];for($i=0;$i<count($points)-1;$i++){for($step=0;$step<20;$step++){$t=$step/20;$out[]=[(float)($points[$i][0]+($points[$i+1][0]-$points[$i][0])*$t),(float)($points[$i][1]+($points[$i+1][1]-$points[$i][1])*$t)];}}$out[]=$points[count($points)-1];return json_decode(json_encode($out),true); }
$coordsA=denseRailFixture($coordsA);$coordsB=denseRailFixture($coordsB);

$snapshot=['id'=>1,'name'=>'Süd → Nord','revision'=>1,'terminals'=>$stations,'segments'=>[['id'=>1,'name'=>'Süd','revision'=>1,'coords'=>$coordsA],['id'=>2,'name'=>'Nord','revision'=>1,'coords'=>$coordsB]]];
$data=App\Services\IntermodalOfferService::emptyData();$data['rail_connection']=$snapshot;
$data['stops']['road_to_rail']=$stations[0];$data['stops']['rail_to_road']=$stations[2];
$data['stops']['pickup']=array_replace($data['stops']['pickup'],['name'=>'Ladestelle Österreich','street'=>'Straße 1','city'=>'Ort','latitude'=>'47.9','longitude'=>'13.9']);
$data['stops']['delivery']=array_replace($data['stops']['delivery'],['name'=>'Kunde Nord','street'=>'Straße 2','city'=>'Ort','latitude'=>'48.3','longitude'=>'14.3']);
if(($argv[1] ?? '')==='save'){
 parse_str(stream_get_contents(STDIN),$post);$data=(new App\Services\IntermodalBlockService())->saveData($pdo,$data,$post,fn()=>['ok'=>true,'lat'=>48.3,'lng'=>14.3]);
 echo json_encode(['data'=>$data,'pdf'=>App\Services\IntermodalRenderer::pdfHtml($data)],JSON_THROW_ON_ERROR);exit;
}
if(in_array(($argv[1] ?? ''),['settings','rail','wien'],true)){
 $segments=[['id'=>1,'name'=>'Süd','from_terminal_id'=>1,'to_terminal_id'=>2,'geometry_json'=>json_encode($coordsA),'source_note'=>'Testdaten','status'=>'verified','is_active'=>1,'revision'=>1],['id'=>2,'name'=>'Nord','from_terminal_id'=>2,'to_terminal_id'=>3,'geometry_json'=>json_encode($coordsB),'source_note'=>'Testdaten','status'=>'functional','is_active'=>1,'revision'=>1]];
 if (($argv[1] ?? '')==='rail') { $actual=App\Services\IntermodalConnectionService::templates()['graz_wels']['path'];$segments[0]['name']='Graz → Wels';$segments[0]['geometry_json']=json_encode($actual);$segments[0]['status']='unreviewed';$segments[0]['source_note']='Korrigierte OSM-Gleisgeometrie'; }
 if (($argv[1] ?? '')==='wien') { $segments[0]['name']='Wels → Wiencont';$segments[0]['geometry_json']=json_encode(App\Services\IntermodalConnectionService::templates()['wels_wien_terminals']['path']);$segments[0]['status']='unreviewed'; }
 $connections=[['id'=>1,'name'=>'Süd → Nord','segment_ids_json'=>'[1,2]','is_active'=>1]];$segment=$segments[0];$connection=$connections[0];$templates=['fixture_rail'=>['stations'=>['Süd','Mitte']]];$availableConnectionIds=[1];$error='';$post=[];
 require __DIR__.'/../../app/Views/settings/intermodal.php';exit;
}
$connections=[['id'=>1,'name'=>'Süd → Nord','terminals'=>$stations],['id'=>2,'name'=>'Nur Süd → Mitte','terminals'=>array_slice($stations,0,2)]];
page_start();echo '<form method="post" action="/save"><div class="uk-grid-small" uk-grid>';
echo App\Services\IntermodalRenderer::formHtml($data,$connections,['AT'=>'Österreich','DE'=>'Deutschland']);
echo '</div><button class="uk-button w-primary uk-margin-top" type="submit">Baustein speichern</button></form>';page_end();
