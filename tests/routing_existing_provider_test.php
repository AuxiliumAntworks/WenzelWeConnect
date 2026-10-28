<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require $path;}});
final class ExistingRoutingPDO extends PDO {
 public int $geo=0; public array $executed=[];
 public function __construct(){}
 public function exec(string $statement):int|false{return 0;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new ExistingRoutingStatement($this,$query);}
 public function lastInsertId(?string $name=null):string|false{return '91';}
}
final class ExistingRoutingStatement extends PDOStatement {
 public function __construct(private ExistingRoutingPDO $db,private string $sql){}
 public function execute(?array $params=null):bool{$this->db->executed[]=[$this->sql,$params];return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{
  if(str_contains($this->sql,'SELECT latitude,longitude'))return ['latitude'=>'50','longitude'=>(($this->db->geo++%2)?'4.7':'4'),'display_name'=>'synthetic','precision_code'=>'address'];
  if(str_contains($this->sql,'SELECT distance_m,duration_s'))return ['distance_m'=>12340,'duration_s'=>1200,'provider'=>App\Services\RouteDistanceService::PROVIDER];
  if(str_contains($this->sql,'SELECT id, name FROM customers'))return ['id'=>1,'name'=>'Synthetic customer'];
  throw new RuntimeException('Unexpected read: '.$this->sql);
 }
 public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'WHERE id=:id AND customer_id=:customer_id AND route_cache_key=:route_cache_key')?91:false;}
}
$checks=0;$check=static function(bool $ok,string $why)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($why);};
$before=getenv('TOLL_ROUTING_BASE_URL');putenv('TOLL_ROUTING_BASE_URL=http://127.0.0.1:1/must-never-be-called');
try{
 $address=['customer_id'=>1,'street'=>'Teststraße 1','zip'=>'1000','city'=>'Testort','country_code'=>'DE'];$pdo=new ExistingRoutingPDO;
 $route=App\Services\RouteDistanceService::calculate($pdo,$address,$address,'https://existing-router.invalid');
 $check($route['distance_m']===12340&&$route['duration_s']===1200,'Existing distance and duration retained');
 $check($route['provider']===App\Services\RouteDistanceService::PROVIDER&&$route['cached'],'Existing provider and cache retained');
 $check(($route['breakdown']['status']??null)==='unavailable','No synthetic country classification claimed');
 $check($pdo->geo===2,'Existing geocoding cache used');
 $saved=App\Services\RouteDistanceService::saveForCustomer($pdo,1,'Synthetic route',$route,1);$check($saved['id']===91,'Existing save supported');
 $inserts=array_values(array_filter($pdo->executed,static fn($x)=>str_contains($x[0],'INSERT INTO customer_routes')));
 $check(count($inserts)===1&&$inserts[0][1][':distance_m']===12340&&$inserts[0][1][':route_provider']===$route['provider'],'Original route stored without HGV requirement');
 $check(!is_file(dirname(__DIR__).'/app/Services/Routing/OrsClient.php'),'Own-router implementation removed');
 echo "OK: $checks existing-routing checks; isolated synthetic PDO, no network or production database.\n";
}finally{if($before===false)putenv('TOLL_ROUTING_BASE_URL');else putenv('TOLL_ROUTING_BASE_URL='.$before);}
