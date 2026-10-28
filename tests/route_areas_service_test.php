<?php
declare(strict_types=1);
spl_autoload_register(static function($c){if(str_starts_with($c,'App\\')){$p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require $p;}});
final class AreaPDO extends PDO {
 public array $cache=[],$queries=[];public int $geo=0;
 public function __construct(){}
 public function exec(string $s):int|false{return 0;}
 public function prepare(string $q,array $o=[]):PDOStatement|false{return new AreaStatement($this,$q);}
 public function lastInsertId(?string $name=null):string|false{return '91';}
}
final class AreaStatement extends PDOStatement {
 private array $params=[];
 public function __construct(private AreaPDO $db,private string $sql){}
 public function execute(?array $params=null):bool{$this->params=$params??[];$this->db->queries[]=[$this->sql,$params];
  if(str_starts_with($this->sql,'REPLACE INTO route_distance_cache')){$row=[];foreach($params as $k=>$v)$row[ltrim($k,':')]=$v;$this->db->cache[$params[':cache_key']]=$row;}
  if(str_starts_with($this->sql,'UPDATE route_distance_cache'))$this->db->cache[$params[':cache_key']]['raw_json']=$params[':raw_json'];return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{
  if(str_contains($this->sql,'SELECT latitude,longitude'))return ['latitude'=>'50.86','longitude'=>(($this->db->geo++%2)?'4.395':'4.351'),'display_name'=>'synthetic','precision_code'=>'address'];
  if(str_contains($this->sql,'SELECT distance_m,duration_s'))return $this->db->cache[$this->params[':cache_key']]??false;
  if(str_contains($this->sql,'SELECT id, name FROM customers'))return ['id'=>1,'name'=>'Synthetic customer'];throw new RuntimeException('Unexpected fetch');}
 public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'WHERE id=:id AND customer_id=:customer_id AND route_cache_key=:route_cache_key')?91:false;}
}
$n=0;function ck(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
$log=getenv('ROUTE_AREAS_HTTP_LOG');if(!$log||is_link($log))throw new RuntimeException('Explicit isolated HTTP log required');file_put_contents($log,'');
$pdo=new AreaPDO;$address=['customer_id'=>1,'street'=>'Teststraße 1','zip'=>'1000','city'=>'Testort','country_code'=>'BE'];$base='http://127.0.0.1:8124';
$first=App\Services\RouteDistanceService::calculate($pdo,$address,$address,$base);ck($first['distance_m']===5924,'Original distance preserved');ck(!$first['cached'],'First request loads route');ck($first['breakdown']['belgium'][0]['road_type']==='urban','Geographic analysis reaches existing result');
$requests=array_map(fn($s)=>json_decode($s,true),file($log,FILE_IGNORE_NEW_LINES));ck(count($requests)===1,'One HTTP request');ck($requests[0]['query']===['overview'=>'full','geometries'=>'geojson','annotations'=>'distance','steps'=>'false','alternatives'=>'false'],'Same existing OSRM path with full geometry, no second routing provider');
$second=App\Services\RouteDistanceService::calculate($pdo,$address,$address,$base);ck($second['cached']&&$second['breakdown']===$first['breakdown'],'Cached result preserves breakdown');ck(count(file($log))===1,'No external call on repeated calculation');
$key=array_key_first($pdo->cache);$raw=json_decode($pdo->cache[$key]['raw_json'],true);$raw['_weconnect_areas']['version']='previous';$pdo->cache[$key]['raw_json']=json_encode($raw);
$third=App\Services\RouteDistanceService::calculate($pdo,$address,$address,$base);ck($third['breakdown']===$first['breakdown'],'Changed analysis version recomputes against original cached route');ck(count(file($log))===1,'Geodata update does not recalculate route externally');ck(count(array_filter($pdo->queries,fn($q)=>str_starts_with($q[0],'UPDATE route_distance_cache')))===1,'Updated result cached once');
$saved=App\Services\RouteDistanceService::saveForCustomer($pdo,1,'Synthetic',$third,1);ck($saved['id']===91,'Existing customer save retained');$inserts=array_values(array_filter($pdo->queries,fn($q)=>str_contains($q[0],'INSERT INTO customer_routes')));ck($inserts[0][1][':distance_m']===5924&&$inserts[0][1][':route_cache_key']===$key,'Same distance and cache link stored');
$missing=App\Services\RouteDistanceService::calculate($pdo,$address,$address,$base.'/no-geometry');ck($missing['distance_m']===5924&&$missing['breakdown']['status']==='unavailable','Unsupported geometry does not break existing total');
try{App\Services\RouteDistanceService::calculate($pdo,$address,$address,$base.'/unavailable');throw new LogicException('Expected error');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'503'),'Provider error remains visible');}
echo "OK: $n HTTP, cache invalidation, service and save checks.\n";
