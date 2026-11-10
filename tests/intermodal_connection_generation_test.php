<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\IntermodalConnectionGenerationService as Generator;
use App\Services\IntermodalConnectionService as Catalog;
function ensure(bool $value,string $message): void {if (!$value) throw new RuntimeException($message);}
function terminal(int $id,string $direction='both'): array {return ['id'=>$id,'name'=>'Terminal Österreich '.$id,'street'=>'Gleisstraße 1','zip'=>'1000','city'=>'Ort','country_code'=>'AT','latitude'=>48+$id*.01,'longitude'=>14,'notes'=>'','is_active'=>1,'direction'=>$direction];}
function leg(int $id,int $from,int $to,array $changes=[]): array {
 return array_replace(['id'=>$id,'name'=>'Abschnitt '.$id,'from_terminal_id'=>$from,'to_terminal_id'=>$to,'geometry_json'=>json_encode([[48+$from*.01,14],[48+$to*.01,14]]),'source_note'=>'Test','status'=>'functional','is_verified'=>0,'is_active'=>1,'revision'=>1],$changes);
}
function fixture(array $legs,array $terminals): PDO {
 $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,latitude REAL,longitude REAL,notes TEXT,is_active INTEGER,direction TEXT)');
 $pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,geometry_json TEXT,source_note TEXT,status TEXT,is_verified INTEGER,is_active INTEGER,revision INTEGER)');
 $pdo->exec('CREATE TABLE offer_intermodal_connections (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,segment_ids_json TEXT,is_active INTEGER,revision INTEGER DEFAULT 1,updated_by INTEGER,updated_at TEXT)');
 foreach (['offer_intermodal_terminals'=>$terminals,'offer_intermodal_rail_segments'=>$legs] as $table=>$rows) foreach ($rows as $row) {
  $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
 }
 return $pdo;
}
$generator=new Generator();$catalog=new Catalog();$terminals=array_map('terminal',range(1,5));
// Alternative direct path and cycle: preserve every directed simple path, never invent reverse legs.
$legs=[leg(1,1,2),leg(2,2,3,['status'=>'verified']),leg(3,1,3),leg(4,3,1),leg(5,4,5,['status'=>'unreviewed']),leg(6,4,5,['is_active'=>0])];
$pdo=fixture($legs,$terminals);$before=$catalog->segments($pdo);
$pdo->exec("INSERT INTO offer_intermodal_connections (name,segment_ids_json,is_active,revision) VALUES ('Manuell deaktiviert','[1, 2]',0,7)");
$result=$generator->generate($pdo,42);
ensure($result===['created'=>6,'existing'=>1,'usable_segments'=>4,'excluded_segments'=>2,'disconnected_junctions'=>0,'junction_terminals'=>[]],'Every valid directed path created, inactive existing chain skipped');
$rows=$catalog->connections($pdo);$keys=array_map(fn($r)=>implode(',',json_decode($r['segment_ids_json'],true)),$rows);sort($keys);
ensure($keys===['1','1,2','2','2,4','3','4','4,1'],'All paths and alternatives, no loops or invented reverse directions');
$old=$pdo->query('SELECT * FROM offer_intermodal_connections WHERE id=1')->fetch(PDO::FETCH_ASSOC);
ensure($old['name']==='Manuell deaktiviert' && $old['is_active']===0 && $old['revision']===7,'Preserve existing names, inactive state and revisions');
foreach ($rows as $row) if ($row['is_active']) { $snapshot=$catalog->snapshot($pdo,(int)$row['id']);ensure(count($snapshot['terminals'])===count(json_decode($row['segment_ids_json'],true))+1,'Every created row is usable in offers');ensure((int)$row['updated_by']===42,'Actor recorded'); }
ensure($catalog->segments($pdo)===$before,'No segment or geometry mutation');
ensure($generator->generate($pdo,43)['created']===0 && $catalog->connections($pdo)===$rows,'Repeated run is a no-op');
// Endpoints can be restricted while a terminal remains usable in transit.
$restricted=[terminal(1,'road_to_rail'),terminal(2,'road_to_rail'),terminal(3,'rail_to_road')];
$plan=$generator->plan([leg(1,1,2),leg(2,2,3)],$restricted);
ensure($plan['paths']===[[1,2],[2]],'Endpoint restrictions do not incorrectly reject an intermediate terminal');
// Same terminal ID with disconnected track endpoints must not produce a connection.
$offset=leg(2,2,3);
// Actual nearby test endpoints, both inside the 3 km terminal tolerance, >250 m apart.
$offset['geometry_json']=json_encode([[48.023,14],[48.03,14]]);
ensure($generator->plan([leg(1,1,2),$offset],$terminals)['paths']===[[1],[2]],'Track junction gaps are excluded');
ensure($generator->plan([leg(1,1,2),$offset],$terminals)['junction_terminals']===['Terminal Österreich 2'],'Disconnected junction names reported');
$bad=[leg(1,1,2,['geometry_json'=>'[]']),leg(2,1,2,['geometry_json'=>'[[1,1],[40,40]]']),leg(3,1,99),leg(4,1,1)];
ensure($generator->plan($bad,$terminals)['paths']===[],'Incomplete, missing-terminal and self-loop segments are excluded');
$inactive=$terminals;$inactive[1]['is_active']=0;
ensure($generator->plan([leg(1,1,2)],$inactive)['paths']===[],'Inactive terminal is excluded');
ensure($generator->generate(fixture([],[]),1)===['created'=>0,'existing'=>0,'usable_segments'=>0,'excluded_segments'=>0,'disconnected_junctions'=>0,'junction_terminals'=>[]],'Empty catalog is a no-op');
// Transaction rollback after a later write fails, without swallowing the DB error.
$broken=fixture([leg(1,1,2),leg(2,2,3)],$terminals);
$broken->exec("CREATE TRIGGER fail_second BEFORE INSERT ON offer_intermodal_connections WHEN (SELECT COUNT(*) FROM offer_intermodal_connections)=1 BEGIN SELECT RAISE(ABORT,'test write failure'); END");
try {$generator->generate($broken,1);throw new RuntimeException('Expected database error');}catch(PDOException $expected){}
ensure((int)$broken->query('SELECT COUNT(*) FROM offer_intermodal_connections')->fetchColumn()===0 && !$broken->inTransaction(),'All-or-nothing writes');
// A dense directed acyclic network has exponentially many alternatives: never silently truncate.
$dense=[];$denseTerminals=array_map('terminal',range(1,15));$id=1;
for($a=1;$a<=15;$a++)for($b=$a+1;$b<=15;$b++){
 $points=[];for($n=$a;$n<=$b;$n++)$points[]=[48+$n*.01,14];
 $dense[]=leg($id++,$a,$b,['geometry_json'=>json_encode($points)]);
}
$large=fixture($dense,$denseTerminals);
try {$generator->generate($large,1);throw new RuntimeException('Expected size limit');}catch(DomainException $expected){ensure(str_contains($expected->getMessage(),'keine Bahnverbindungen angelegt'),'Explicit complete-run failure');}
ensure((int)$large->query('SELECT COUNT(*) FROM offer_intermodal_connections')->fetchColumn()===0,'Oversized catalog never partially created');
// Production-shaped tree: the Wola junction blocks exactly four of 15 topological paths.
$treeTerminals=array_map('terminal',range(1,7));
$tree=[leg(1,1,3),leg(2,2,3),leg(3,3,4),leg(4,1,7,['geometry_json'=>json_encode([[48.01,14],[48.04,14],[48.07,14]])]),leg(5,4,5),leg(6,5,6,['geometry_json'=>json_encode([[48.053,14],[48.06,14]])])];
$treePlan=$generator->plan($tree,$treeTerminals);
ensure(count($treePlan['paths'])===11 && $treePlan['disconnected_junctions']===1,'Eleven usable paths, one disconnected junction');
$longTerminals=$terminals;foreach($longTerminals as &$t){$t['name']=str_repeat('Österreich ',30);}unset($t);
$longPdo=fixture([leg(1,1,2)],$longTerminals);$generator->generate($longPdo,1);
ensure(mb_strlen($catalog->connections($longPdo)[0]['name'])<=190,'Names respect DB length while preserving Unicode');
$controller=file_get_contents(dirname(__DIR__).'/app/Http/Controller/IntermodalSettingsController.php');
// Seit 05.11.2026 ohne Oberfläche: Die Einstellungen bieten keine Generierung mehr an (Service bleibt bestehen).
ensure(!str_contains($controller,"generate_connections") && str_contains($controller,"Auth::requirePermission('offers.templates')"),'Generation action removed from settings, permission guard unchanged');
echo "intermodal connection generation tests passed\n";
