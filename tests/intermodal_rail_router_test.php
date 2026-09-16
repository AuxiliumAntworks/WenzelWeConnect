<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; }
function offer_setting_value(string $key,mixed $default=null): mixed { return $GLOBALS['railRouterSettings'][$key] ?? $default; }
use App\Services\IntermodalConnectionService as Catalog;
use App\Services\IntermodalRoutingService as Routing;

function must(bool $value,string $message): void { if(!$value)throw new RuntimeException($message); }
function rejects(callable $action,string $fragment): void { try{$action();}catch(DomainException $e){must(str_contains($e->getMessage(),$fragment),$e->getMessage());return;}throw new RuntimeException('Expected validation: '.$fragment); }

$GLOBALS['railRouterSettings']=[];

// OSRM-kompatible Antwort (GeoJSON = [lon,lat]); Transport ist injizierbar.
$osrm=static function(array $lonLatCoords,string $code='Ok'): array {
    return ['ok'=>true,'json'=>['code'=>$code,'routes'=>[[
        'distance'=>412345.6,'duration'=>18000.0,
        'geometry'=>['type'=>'LineString','coordinates'=>$lonLatCoords],
    ]]]];
};
$denseLonLat=static function(array $latLngPoints): array {
    $out=[];
    for($i=0;$i<count($latLngPoints)-1;$i++){
        for($step=0;$step<25;$step++){
            $t=$step/25;
            $lat=$latLngPoints[$i][0]+($latLngPoints[$i+1][0]-$latLngPoints[$i][0])*$t;
            $lng=$latLngPoints[$i][1]+($latLngPoints[$i+1][1]-$latLngPoints[$i][1])*$t;
            $out[]=[$lng,$lat];
        }
    }
    $end=$latLngPoints[count($latLngPoints)-1];
    $out[]=[$end[1],$end[0]];
    return $out;
};

// --- railRoute: Auswertung, Achsen-Reihenfolge, URL-Aufbau ---
$capturedUrl='';
$transport=function(string $url,int $timeout)use(&$capturedUrl,$osrm,$denseLonLat): array {
    $capturedUrl=$url;
    must($timeout===10,'Standard-Timeout ist auf zehn Sekunden begrenzt');
    return $osrm($denseLonLat([[48.0,14.0],[48.10,14.10]]));
};
$route=Routing::railRoute(48.0,14.0,48.10,14.10,$transport);
must(!empty($route['ok']),'railRoute erfolgreich');
must($route['coords'][0]===[48.0,14.0],'GeoJSON [lon,lat] wird zu [lat,lng] gedreht');
must(abs($route['distance_m']-412345.6)<0.01 && abs($route['duration_s']-18000.0)<0.01,'Distanz/Dauer werden durchgereicht');
must(str_contains($capturedUrl,'/route/v1/train/'),'Profilpfad im Aufruf');
must(str_contains($capturedUrl,'14,48;14.1,48.1'),'Koordinaten in lon,lat;lon,lat-Reihenfolge');
must(str_contains($capturedUrl,'geometries=geojson'),'GeoJSON angefordert');
Routing::railRoute(48.0,14.0,48.10,14.10,$transport,timeout:60);

// --- railRoute: Router meldet keine Route ---
$noRoute=Routing::railRoute(48.0,14.0,48.10,14.10,static fn(string $u,int $t)=>['ok'=>true,'json'=>['code'=>'NoRoute','message'=>'Impossible route']]);
must(empty($noRoute['ok']) && str_contains($noRoute['message'],'Impossible route'),'Router-Fehlermeldung wird übernommen');

// --- railRoute: Dienst nicht erreichbar ---
$down=Routing::railRoute(48.0,14.0,48.10,14.10,static fn(string $u,int $t)=>['ok'=>false,'message'=>'Externer Kartendienst konnte nicht erreicht werden.']);
must(empty($down['ok']) && str_contains($down['message'],'nicht erreicht'),'Transportfehler wird durchgereicht');

// --- railRoute: ungültige Koordinaten ---
must(empty(Routing::railRoute(120.0,14.0,48.0,14.0,$transport)['ok']),'Ungültige Latitude abgewiesen');

// --- Profil-/Basis-URL-Absicherung ---
$GLOBALS['railRouterSettings']=['intermodal_rail_router_profile'=>'train; rm -rf','intermodal_rail_router_url'=>'https://rail.example.test/eu/'];
must(Routing::railRouterProfile()==='train','Ungültiges Profil fällt auf train zurück');
must(Routing::railRouterBaseUrl()==='https://rail.example.test/eu','Basis-URL ohne Schrägstrich am Ende');
$GLOBALS['railRouterSettings']=[];

// Ohne konfigurierten Bahn-Router: kein externer Aufruf, sprechende Meldung; der
// Verlauf wird stattdessen über das OSM-/OpenRailwayMap-Schienennetz ermittelt.
must(!Routing::railRouterConfigured(),'Bahn-Router ist standardmäßig nicht konfiguriert');
$noRouter=Routing::railRoute(48.0,14.0,48.10,14.10);
must(empty($noRouter['ok']) && str_contains($noRouter['message'],'Kein Bahn-Router konfiguriert'),'Ohne Router-URL sprechende Meldung statt externem Aufruf');

// Einstellungsformular: URL-Prüfung
must(Routing::normalizeServiceUrl('')==='' && Routing::normalizeServiceUrl('  ')==='' ,'Leeres Feld ist erlaubt (Vorgabe)');
must(Routing::normalizeServiceUrl('https://overpass.kumi.systems/api/interpreter')==='https://overpass.kumi.systems/api/interpreter','Gültige https-URL bleibt erhalten');
rejects(fn()=>Routing::normalizeServiceUrl('http://overpass.example/api'),'https://-Adresse');
rejects(fn()=>Routing::normalizeServiceUrl('overpass.example'),'https://-Adresse');
must(Routing::normalizeServiceUrl('https://t.example/{z}/{x}/{y}.png',true)==='https://t.example/{z}/{x}/{y}.png','Kachel-URL mit Platzhaltern');
rejects(fn()=>Routing::normalizeServiceUrl('https://t.example/tiles.png',true),'{z}');

// Router endpoints remain on the actual track; terminal offsets are validated.
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY, name TEXT, direction TEXT, street TEXT, zip TEXT, city TEXT, country_code TEXT, latitude REAL, longitude REAL, notes TEXT, is_active INTEGER)');
$st=$pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach([[1,'Terminal A',48.0,14.0],[2,'Terminal B',48.10,14.10]] as [$id,$name,$lat,$lon])$st->execute([$id,$name,'both','Gleisstraße 1','1000','Ort','AT',$lat,$lon,'',1]);
$service=new Catalog();

// Router rastet ~120 m neben den Terminals ein.
$offsetLine=$denseLonLat([[48.0009,14.0009],[48.0991,14.0991]]);
$coords=$service->routerProposal($pdo,1,2,static fn(string $u,int $t)=>$osrm($offsetLine));
must($coords[0]===[48.0009,14.0009],'Actual first track point retained');
must($coords[count($coords)-1]===[48.0991,14.0991],'Actual last track point retained');
must(count($coords)>20,'Dichter Verlauf bleibt erhalten');

// Zu grober Verlauf (nur 2 Punkte) verbleibt als Lücke -> Freigabe blockiert.
rejects(fn()=>$service->routerProposal($pdo,1,2,static fn(string $u,int $t)=>$osrm([[14.0,48.0],[14.10,48.10]])),'unvollständig');

// Gleiche Terminals sind unzulässig.
rejects(fn()=>$service->routerProposal($pdo,1,1,static fn(string $u,int $t)=>$osrm($offsetLine)),'verschiedene Terminals');

// Router liefert nichts -> sprechende Fehlermeldung.
rejects(fn()=>$service->routerProposal($pdo,1,2,static fn(string $u,int $t)=>['ok'=>false,'message'=>'Der Bahn-Router konnte nicht erreicht werden.']),'nicht erreicht');

parse_str(parse_url($capturedUrl,PHP_URL_QUERY),$query);
must($query['radiuses']==='3000;3000','Provider snap search bounded to terminal tolerance');
$broken=$denseLonLat([[48,14],[48.1,14.1]]);$broken[10]=null;
must(empty(Routing::railRoute(48,14,48.1,14.1,fn()=>$osrm($broken))['ok']),'Missing source point must not silently be skipped');
must(empty(Routing::railRoute(NAN,14,48.1,14.1,$transport)['ok']),'Non-finite terminal coordinates rejected');
rejects(fn()=>$service->routerProposal($pdo,1,2,fn()=>$osrm($denseLonLat([[48.04,14],[48.1,14.1]]))),'mehr als 3 km');
echo "intermodal rail router tests passed\n";
