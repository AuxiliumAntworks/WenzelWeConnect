<?php
declare(strict_types=1);
require __DIR__.'/support/toll_fixture.php';
use App\Services\RouteDistanceService;
$pdo=tollTestConnection();$db=tollTestFixture($pdo);
function questions(PDO $p):int{return (int)$p->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];}
try{
 $pdo->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255))');$pdo->exec("INSERT INTO customers VALUES(1,'Synthetic')");RouteDistanceService::ensureSchema($pdo);
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/474_customer_route_toll_vehicle.sql')) as $sql)$pdo->exec($sql);
 $a=['street'=>'Teststraße','zip'=>'1000','city'=>'Test','country_code'=>'AT','lat'=>48,'lng'=>16];$c=['sender'=>$a,'recipient'=>$a,'distance_m'=>12340,'route_cache_key'=>str_repeat('f',64)];
 RouteDistanceService::saveForCustomer($pdo,1,'Perf',$c,1);
 $result=['environment'=>'isolated local MariaDB; plain PDO (no production request schema cache); 100 existing-route saves per variant; no external requests'];
 foreach(['legacy'=>$c,'vehicle'=>$c+['toll_vehicle'=>['axles'=>'5','vehicle_weight_t'=>'18','combination_weight_t'=>'40','euro_class'=>'6','co2_class'=>'3']]] as $name=>$input){$q=questions($pdo);$start=hrtime(true);for($i=0;$i<100;$i++)RouteDistanceService::saveForCustomer($pdo,1,'Perf',$input,1);$ms=(hrtime(true)-$start)/1e6;$queries=questions($pdo)-$q-1;$result[$name]=['iterations'=>100,'mean_ms'=>$ms/100,'sql_per_save'=>$queries/100];}
 $result['php_peak_bytes']=memory_get_peak_usage(true);echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
