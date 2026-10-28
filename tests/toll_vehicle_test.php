<?php
declare(strict_types=1);
require __DIR__.'/support/toll_fixture.php';
use App\Services\Toll\{VehicleProfile,VehicleProfileError};
use App\Services\{RouteDistanceService,RouteAddressService};
$n=0;function ck(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
function bad(mixed $input,string $field):void{try{VehicleProfile::normalize($input);}catch(VehicleProfileError $e){ck(isset($e->fields[$field]),'Error mapped to '.$field);return;}throw new RuntimeException('Invalid profile accepted');}
ck(VehicleProfile::fromPost([])===null,'Legacy request distinguished from explicit clearing');
ck(VehicleProfile::fromPost(['toll_vehicle'=>[]])===[],'Empty profile allowed for distance-only use');
$p=VehicleProfile::normalize(['axles'=>'05','vehicle_weight_t'=>'18,000','combination_weight_t'=>'40.125','euro_class'=>'6','co2_class'=>'3','travel_date'=>'2028-02-29']);
ck($p===['axles'=>'5','vehicle_weight_t'=>'18','combination_weight_t'=>'40.125','euro_class'=>'6','co2_class'=>'3','travel_date'=>'2028-02-29'],'Exact normalization of vehicle facts');
foreach([['axles'=>['5']],['axles'=>'5.5'],['axles'=>'1'],['axles'=>'100']] as $v)bad($v,'axles');
foreach(['0','-3','4e1','40.0001','1000','<script>'] as $v)bad(['vehicle_weight_t'=>$v],'vehicle_weight_t');
bad(['vehicle_weight_t'=>'40','combination_weight_t'=>'18'],'combination_weight_t');bad(['euro_class'=>'7'],'euro_class');bad(['co2_class'=>'0'],'co2_class');bad(['travel_date'=>'2026-02-29'],'travel_date');bad(['travel_date'=>'0000-01-01'],'travel_date');bad('not an array','axles');
ck(VehicleProfile::normalize(['euro_class'=>'0','co2_class'=>'5'])===['euro_class'=>'0','co2_class'=>'5'],'No inferred Euro/CO2 class');ck(VehicleProfile::normalize(['vehicle_weight_t'=>'3.501'])['vehicle_weight_t']==='3.501','Kilogram precision at tariff threshold');
$pdo=tollTestConnection();$db=tollTestFixture($pdo);
try{
 $pdo->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255))');$pdo->exec("INSERT INTO customers VALUES(1,'Synthetic customer')");RouteDistanceService::ensureSchema($pdo);
 $a=['customer_id'=>1,'street'=>'Teststraße 1','zip'=>'1000','city'=>'Testort','country_code'=>'AT','lat'=>48,'lng'=>16];
 $calc=['sender'=>$a,'recipient'=>$a,'distance_m'=>12340,'duration_s'=>1200,'route_cache_key'=>str_repeat('a',64),'provider'=>RouteDistanceService::PROVIDER];
 $saved=RouteDistanceService::saveForCustomer($pdo,1,'Legacy',$calc,3);ck($saved['id']>0,'Distance-only legacy save before migration');
 try{RouteDistanceService::saveForCustomer($pdo,1,'Must not change',$calc+['toll_vehicle'=>$p],3);throw new LogicException('Expected missing schema');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'474'),'Missing schema gives actionable failure before write');}
 ck(RouteDistanceService::findSavedRoute($pdo,$saved['id'])['route_name']==='Legacy','Failed profile save does not partially change route');
 $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/474_customer_route_toll_vehicle.sql');for($i=0;$i<2;$i++)foreach(App\Database\MigrationRunner::splitStatements($sql) as $stmt)$pdo->exec($stmt);
 App\Core\DatabaseSchema::forget($pdo);
 $saved=RouteDistanceService::saveForCustomer($pdo,1,'With vehicle',$calc+['toll_vehicle'=>$p],3);$row=RouteDistanceService::findSavedRoute($pdo,$saved['id']);ck(VehicleProfile::fromStored($row['toll_vehicle_json'])===$p,'Vehicle saved in same customer row');
 ck(RouteAddressService::initialRelations($pdo,['route_id'=>$saved['id']])[0]['toll_vehicle']===$p,'Saved route reopens with vehicle facts');
 RouteDistanceService::saveForCustomer($pdo,1,'Old open form',$calc,3);$row=RouteDistanceService::findSavedRoute($pdo,$saved['id']);ck(VehicleProfile::fromStored($row['toll_vehicle_json'])===$p,'Legacy open form preserves existing profile');
 RouteDistanceService::saveForCustomer($pdo,1,'Cleared',$calc+['toll_vehicle'=>[]],3);ck(RouteDistanceService::findSavedRoute($pdo,$saved['id'])['toll_vehicle_json']===null,'Explicitly empty fields clear profile');
 $calc['recipient']['city']='Second route';$new=RouteDistanceService::saveForCustomer($pdo,1,'New profile',$calc+['toll_vehicle'=>$p],3);ck($new['id']!==$saved['id']&&VehicleProfile::fromStored(RouteDistanceService::findSavedRoute($pdo,$new['id'])['toll_vehicle_json'])===$p,'Insert and update both persist profile');
 ck((int)$row['distance_m']===12340&&$row['route_cache_key']===str_repeat('a',64),'Existing route distance/cache key unchanged');
 echo "OK: $n vehicle validation, additive migration, save/reload and old-form compatibility checks.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
