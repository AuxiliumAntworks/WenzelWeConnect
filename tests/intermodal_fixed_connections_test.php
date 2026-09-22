<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; }
function offer_setting_value(string $key,mixed $default=null): mixed { return $default; }
use App\Services\IntermodalConnectionService as Catalog;
use App\Services\IntermodalBlockService as Block;
use App\Services\IntermodalOfferService as Offer;
use App\Services\IntermodalMapService as Map;
use App\Services\IntermodalRenderer as Renderer;
function must(bool $value,string $message): void { if(!$value)throw new RuntimeException($message); }
function rejects(callable $action,string $fragment): void { try{$action();}catch(DomainException $e){must(str_contains($e->getMessage(),$fragment),$e->getMessage());return;}throw new RuntimeException('Expected validation: '.$fragment); }
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY, name TEXT, direction TEXT, street TEXT, zip TEXT, city TEXT, country_code TEXT, latitude REAL, longitude REAL, notes TEXT, is_active INTEGER)');
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,geometry_json TEXT,source_note TEXT,status TEXT,is_verified INTEGER,is_active INTEGER,revision INTEGER DEFAULT 1,updated_by INTEGER,updated_at TEXT)');
$pdo->exec('CREATE TABLE offer_intermodal_connections (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,segment_ids_json TEXT,is_active INTEGER,revision INTEGER DEFAULT 1,updated_by INTEGER,updated_at TEXT)');
$st=$pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach([[1,'Güterterminal Süd',48,14],[2,'Terminal Mitte',48.1,14.1],[3,'Terminal Nord',48.2,14.2],[4,'Anderes Terminal',49,15]] as [$id,$name,$lat,$lon])$st->execute([$id,$name,'both','Gleisstraße 1','1000','Ort','AT',$lat,$lon,'',1]);
$service=new Catalog();must($service->ready($pdo),'Migration readiness');
$geo=fn(array $points)=>json_encode(['type'=>'Feature','geometry'=>['type'=>'LineString','coordinates'=>array_map(fn($p)=>[$p[1],$p[0]],$points)]]);
$coordsA=[[48,14],[48.04,14.02],[48.1,14.1]];$coordsB=[[48.1,14.1],[48.13,14.18],[48.2,14.2]];
function denseRailFixture(array $points): array { $out=[];for($i=0;$i<count($points)-1;$i++){for($step=0;$step<20;$step++){$t=$step/20;$out[]=[(float)($points[$i][0]+($points[$i+1][0]-$points[$i][0])*$t),(float)($points[$i][1]+($points[$i+1][1]-$points[$i][1])*$t)];}}$out[]=$points[count($points)-1];return json_decode(json_encode($out),true); }
$coordsA=denseRailFixture($coordsA);$coordsB=denseRailFixture($coordsB);

$base=['name'=>'Abschnitt Süd','from_terminal_id'=>1,'to_terminal_id'=>2,'source_note'=>'Testdaten für Regression','status'=>'verified','is_active'=>1];
$a=$service->saveSegment($pdo,$base,$geo($coordsA),7);
$b=$service->saveSegment($pdo,array_replace($base,['name'=>'Abschnitt Nord','from_terminal_id'=>2,'to_terminal_id'=>3]),$geo($coordsB),7);
$c=$service->saveConnection($pdo,['name'=>'Süd → Nord','segment_ids'=>[$a,$b],'is_active'=>1],7);
$snapshot=$service->snapshot($pdo,$c);
must(array_column($snapshot['terminals'],'terminal_id')===[1,2,3],'Ordered fixed terminals');
must($snapshot['segments'][0]['coords']===$coordsA,'Preserve exact geometry including bends');
rejects(fn()=>$service->saveConnection($pdo,['name'=>'Falsch','segment_ids'=>[$b,$a],'is_active'=>1],7),'nicht aneinander');
rejects(fn()=>$service->saveConnection($pdo,['name'=>'Doppelt','segment_ids'=>[$a,$a],'is_active'=>1],7),'unterschiedliche');
rejects(fn()=>$service->saveSegment($pdo,array_replace($base,['to_terminal_id'=>4]),$geo($coordsA),7),'Streckenenden');
rejects(fn()=>Catalog::geometry('{"type":"Point","coordinates":[1,2]}'),'LineString');
rejects(fn()=>Catalog::geometry('{"type":"LineString","coordinates":[[999,2],[1,2]]}'),'ungültige');
rejects(fn()=>Catalog::geometry('not json'),'Ungültige');
// Nach einem abgelehnten Speichern bleibt der Verlauf in der Vorschau erhalten.
must(Catalog::editorPreviewGeometry('')==='[]','Ohne Eingabe und ohne gespeicherten Verlauf leere Vorschau');
must(Catalog::editorPreviewGeometry('','[[48,14],[48.1,14.1]]')==='[[48,14],[48.1,14.1]]','Gespeicherter Verlauf bleibt in der Vorschau');
must(json_decode(Catalog::editorPreviewGeometry('{"type":"LineString","coordinates":[[14,48],[14.1,48.1]]}'),true)==[[48,14],[48.1,14.1]],'Übermittelter GeoJSON-Verlauf bleibt als lat/lng-Vorschau erhalten');
must(Catalog::editorPreviewGeometry('kein json','[[1,2],[3,4]]')==='[[1,2],[3,4]]','Ungültige Eingabe fällt auf den gespeicherten Verlauf zurück');
rejects(fn()=>$service->saveSegment($pdo,$base,$geo([[48,14],[49,15],[48.1,14.1]]),7),'Schienenverlauf unvollständig');
$draft=$service->saveSegment($pdo,['name'=>'Ungeprüft','from_terminal_id'=>1,'to_terminal_id'=>3,'is_active'=>1],$geo([[48,14],[48.2,14.2]]),7);
rejects(fn()=>$service->saveConnection($pdo,['name'=>'Nicht zulässig','segment_ids'=>[$draft],'is_active'=>1],7),'geprüft');
$reverse=$service->saveSegment($pdo,array_replace($base,['name'=>'Nordwärts rückwärts','from_terminal_id'=>2,'to_terminal_id'=>1,'reverse_geometry'=>1]),$geo($coordsA),7);
$reverseRow=$pdo->query('SELECT geometry_json FROM offer_intermodal_rail_segments WHERE id='.(int)$reverse)->fetchColumn();
must(json_decode($reverseRow,true)===array_reverse($coordsA),'Explicit reverse direction preserves railway points in reverse order');
$block=new Block();$calls=[];
$geocode=function($query,$country)use(&$calls){$calls[]=[$query,$country];return ['ok'=>true,'lat'=>'47.9','lng'=>'13.9'];};
$post=['intermodal_connection_id'=>$c,'intermodal_map_setting_present'=>1,'intermodal_show_map_pdf'=>1,'intermodal_pickup_street'=>'Straße 1','intermodal_pickup_city'=>'Graz','intermodal_delivery_street'=>'Straße 2','intermodal_delivery_city'=>'Linz','intermodal_pickup_latitude'=>'89','intermodal_road_to_rail_terminal_id'=>4];
$data=$block->saveData($pdo,Offer::emptyData(),$post,$geocode);
must(count($calls)===2,'Geocode addresses automatically');must($data['stops']['pickup']['latitude']==='47.9','Ignore posted coordinates');
must($data['stops']['road_to_rail']['terminal_id']===1,'Ignore arbitrary posted terminal');must($data['rail_connection']===$snapshot,'Offer snapshot captured');
$points=Map::mapPoints($data);must(count($points)===5,'Intermediate terminal included in map');must($points[1]['rail_coords']===$coordsA && $points[2]['rail_coords']===$coordsB,'Exact same rail geometry for map and PDF');
$planData=$data;
foreach (['pickup','delivery'] as $type) { $planData['stops'][$type]['latitude']='';$planData['stops'][$type]['longitude']=''; }
$many=[];for($i=0;$i<501;$i++){$many[]=[48+$i/5000,14+$i/5000];}
$planData['rail_connection']['segments'][0]['coords']=$many;
$plan=Map::pdfRealMapPlan($planData);
must($plan['points'][1]['segment_route']===$many && count($plan['points'][1]['segment_route_px'])===501,'PDF preserves every stored rail point rather than sampling to 240 points');
$data2=$block->saveData($pdo,$data,$post,$geocode);must(count($calls)===2,'Unchanged addresses reuse positions');
$updated=$service->saveSegment($pdo,$base+['id'=>$a,'revision'=>1],$geo(denseRailFixture([[48,14],[48.03,14.07],[48.1,14.1]])),7);
$data2=$block->saveData($pdo,$data,$post,$geocode);must($data2['rail_connection']===$snapshot,'Catalog updates do not change existing offer');
$data3=$block->saveData($pdo,$data,$post+['intermodal_refresh_connection'=>1],$geocode);must($data3['rail_connection']['segments'][0]['coords']!==$coordsA,'Explicit refresh adopts new route');
rejects(fn()=>$service->saveSegment($pdo,$base+['id'=>$a,'revision'=>1],$geo($coordsA),7),'Zwischenzeitlich');
$off=$post;unset($off['intermodal_show_map_pdf']);$without=$block->saveData($pdo,$data,$off,$geocode);
must($without['show_map_pdf']===false,'Unchecked PDF map persists');
$html=Renderer::pdfHtml($without);must(str_contains($html,'Terminal Mitte'),'PDF keeps intermediate terminals');must(!str_contains($html,'<svg')&&!str_contains($html,'Kartendaten')&&!str_contains($html,'Karte derzeit'),'Map off skips rendering, fallback and network');
$pdfEngine=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intermodal-test','default_font'=>'dejavusans']);
$pdfEngine->WriteHTML($html);$pdfBytes=$pdfEngine->Output('', 'S');
must(str_starts_with($pdfBytes,'%PDF-') && strlen($pdfBytes)>1000,'Actual mPDF output succeeds with disabled map and saved terminal chain');
must(str_contains(Renderer::plain($without),'Terminal Mitte'),'Plain output includes route');
must(Offer::effectiveData([])['show_map_pdf']===true,'Legacy map default retained');
must(str_contains(Renderer::pdfMapHtml(Offer::emptyData()),'kein verwendbarer'),'No invented legacy rail path');
$changed=$post;$changed['intermodal_pickup_street']='Unbekannt 22';$failed=$block->saveData($pdo,$data,$changed,fn()=>['ok'=>false]);must($failed['stops']['pickup']['latitude']==='','Failed geocode clears old location after address change');
$pdo->exec('UPDATE offer_intermodal_terminals SET is_active=0 WHERE id=2');must($service->options($pdo)===[],'Inactive intermediate terminal disables new selections');
$still=$block->saveData($pdo,$data,$off,$geocode);must($still['rail_connection']===$snapshot,'Archived route snapshot remains usable');
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),$post,$geocode),'inaktiv');
$form=Renderer::formHtml($data,[['id'=>$c,'name'=>'Süd → Nord','terminals'=>$snapshot['terminals']]],['AT'=>'Österreich']);
must(!str_contains($form,'name="intermodal_pickup_latitude"')&&!str_contains($form,'name="intermodal_road_to_rail_terminal_id"'),'No coordinate or arbitrary terminal fields');
must(str_contains($form,'name="intermodal_ftl_quick_present"')&&str_contains($form,'[from_terminal_id]'),'Required form controls');
$oldData=$data;unset($oldData['rail_connection']);$oldPost=$off;$oldPost['intermodal_connection_id']=0;
$legacySaved=$block->saveData($pdo,$oldData,$oldPost,$geocode);
must($legacySaved['show_map_pdf']===false && $legacySaved['stops']['road_to_rail']['terminal_id']===1,'Legacy terminal assignments preserved when toggling PDF map');
$legacy=file_get_contents(__DIR__.'/../app/Services/IntermodalMapService.php');$plan=substr($legacy,strpos($legacy,'public static function pdfRealMapPlan'));
must(!str_contains($plan,'pdfRailRouteGeometry('),'PDF never recalculates railway route');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');foreach(['get','post'] as $method)must(str_contains($routes,"\$router->{$method}('/system/settings/intermodal', [\\App\\Http\\Controller\\IntermodalSettingsController::class, 'index'], 'offers.templates');"),'Settings access rules');

// Functional status is eligible without claiming a completed expert review.
$pdo->exec('UPDATE offer_intermodal_terminals SET is_active=1 WHERE id=2');
$functionalPost=array_replace($base,['name'=>'Funktional','status'=>'functional','source_note'=>'']);
$functional=$service->saveSegment($pdo,$functionalPost,$geo($coordsA),7);
// The same safe approximation accepted by the proposal must also save and compose.
$pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.012 WHERE id=1');
$nearby=$service->saveSegment($pdo,array_replace($functionalPost,['name'=>'Terminal neben Gleis']),$geo($coordsA),7);
$nearbyConnection=$service->saveConnection($pdo,['name'=>'Mit angenäherter Gleisposition','segment_ids'=>[$nearby],'is_active'=>1],7);
$nearbySnapshot=$service->snapshot($pdo,$nearbyConnection);
must($nearbySnapshot['segments'][0]['coords']===$coordsA,'Saving an approximation preserves actual rail points');
must((float)$nearbySnapshot['terminals'][0]['latitude']===48.012,'Terminal address position remains available for road legs');
$pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.04 WHERE id=1');
rejects(fn()=>$service->saveSegment($pdo,$functionalPost,$geo($coordsA),7),'3 km');
rejects(fn()=>$service->snapshot($pdo,$nearbyConnection),'3 km');
$pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48 WHERE id=1');
$functionalRow=$pdo->query('SELECT * FROM offer_intermodal_rail_segments WHERE id='.(int)$functional)->fetch(PDO::FETCH_ASSOC);
must($functionalRow['status']==='functional' && (int)$functionalRow['is_verified']===0,'Functional does not mean reviewed');
$functionalConnection=$service->saveConnection($pdo,['name'=>'Funktionale Verbindung','segment_ids'=>[$functional,$b],'is_active'=>1],7);
must(in_array($functionalConnection,array_column($service->options($pdo),'id'),true),'Functional route available for new offers');
$functionalData=$block->saveData($pdo,Offer::emptyData(),['intermodal_connection_id'=>$functionalConnection],fn()=>['ok'=>false]);
must($functionalData['rail_connection']['segments'][0]['status']==='functional','Functional status retained in offer snapshot');
must(Map::hasFixedRailRoute($functionalData),'Functional geometry usable by map and PDF');
rejects(fn()=>$service->saveSegment($pdo,array_replace($functionalPost,['status'=>'verified']),$geo($coordsA),7),'Grundlage');
rejects(fn()=>$service->saveSegment($pdo,$functionalPost,$geo([[48,14],[48.1,14.1]]),7),'unvollständig');
rejects(fn()=>$service->saveSegment($pdo,array_replace($functionalPost,['to_terminal_id'=>4]),$geo($coordsA),7),'Streckenenden');
foreach (['invented',['functional']] as $invalid) rejects(fn()=>$service->saveSegment($pdo,array_replace($functionalPost,['status'=>$invalid]),$geo($coordsA),7),'Abschnittsstatus');
$service->saveSegment($pdo,array_replace($functionalPost,['id'=>$functional,'revision'=>1,'status'=>'verified','source_note'=>'Fachlich geprüft']), '',7);
$reviewed=$pdo->query('SELECT * FROM offer_intermodal_rail_segments WHERE id='.(int)$functional)->fetch(PDO::FETCH_ASSOC);
must($reviewed['status']==='verified' && (int)$reviewed['is_verified']===1,'Promotion to reviewed persists');
$service->saveSegment($pdo,array_replace($functionalPost,['id'=>$functional,'revision'=>2,'status'=>'unreviewed']), '',7);
must(!in_array($functionalConnection,array_column($service->options($pdo),'id'),true),'Downgrade blocks new selections');
rejects(fn()=>$service->snapshot($pdo,$functionalConnection),'funktional oder geprüft');
must($functionalData['rail_connection']['segments'][0]['status']==='functional','Existing offer version unchanged by status change');
$service->saveSegment($pdo,array_replace($functionalPost,['id'=>$functional,'revision'=>3]), '',7);
$pdo->exec('UPDATE offer_intermodal_rail_segments SET is_active=0 WHERE id='.(int)$functional);
must(!in_array($functionalConnection,array_column($service->options($pdo),'id'),true),'Inactive functional section remains unavailable');

// Terminal-first selection resolves a unique directed route without a posted connection ID.
$pair=['intermodal_from_terminal_id'=>'1','intermodal_to_terminal_id'=>'3','intermodal_connection_id'=>''];
$automatic=$block->saveData($pdo,Offer::emptyData(),$pair,fn()=>['ok'=>false]);
must($automatic['rail_connection']['id']===$c,'Unique terminal pair resolves server-side, including intermediate terminals');
must(array_column($automatic['rail_connection']['terminals'],'terminal_id')===[1,2,3],'Automatic selection preserves full itinerary');
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),array_replace($pair,['intermodal_to_terminal_id'=>1]),fn()=>['ok'=>false]),'unterschiedliche');
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),array_replace($pair,['intermodal_from_terminal_id'=>3,'intermodal_to_terminal_id'=>1]),fn()=>['ok'=>false]),'keine verwendbare');
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),array_replace($pair,['intermodal_connection_id'=>$nearbyConnection]),fn()=>['ok'=>false]),'passt nicht');
$alternative=$service->saveConnection($pdo,['name'=>'Alternativer Verlauf','segment_ids'=>[$a,$b],'is_active'=>1],7);
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),$pair,fn()=>['ok'=>false]),'Mehrere');
$chosen=$block->saveData($pdo,Offer::emptyData(),array_replace($pair,['intermodal_connection_id'=>$alternative]),fn()=>['ok'=>false]);
must($chosen['rail_connection']['id']===$alternative,'Explicit matching alternative accepted');
$pdo->exec('UPDATE offer_intermodal_connections SET is_active=0 WHERE id='.(int)$alternative);
$pdo->exec('UPDATE offer_intermodal_connections SET is_active=0 WHERE id='.(int)$c);
$preserved=$block->saveData($pdo,$data,array_replace($pair,['intermodal_connection_id'=>$c]),fn()=>['ok'=>false]);
must($preserved['rail_connection']===$snapshot,'Terminal-first saving preserves archived offer snapshot exactly');
rejects(fn()=>$block->saveData($pdo,Offer::emptyData(),$pair,fn()=>['ok'=>false]),'keine verwendbare');
rejects(fn()=>$block->saveData($pdo,$data,array_replace($pair,['intermodal_connection_id'=>$c,'intermodal_refresh_connection'=>1]),fn()=>['ok'=>false]),'aktive');
$legacyPair=$block->saveData($pdo,$oldData,array_replace($pair,['intermodal_connection_id'=>'0']),fn()=>['ok'=>false]);
must(empty($legacyPair['rail_connection']['id']) && $legacyPair['stops']['road_to_rail']['terminal_id']===1,'Existing legacy pair preserved, never invented for new offers');
echo "intermodal fixed connections tests passed\n";
