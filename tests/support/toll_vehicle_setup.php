<?php
declare(strict_types=1);
require __DIR__.'/toll_fixture.php';
$root=dirname(__DIR__,2);$file=$root.'/toll-vehicle-fixture.json';
if(($argv[1]??'')==='cleanup'){$cfg=json_decode(file_get_contents($file),true);$pdo=tollTestConnection($cfg['database']);$pdo->exec('DROP DATABASE `'.$cfg['database'].'`');unlink($file);exit;}
if(is_file($file))throw new RuntimeException('Existing fixture must be cleaned first');
$pdo=tollTestConnection();$db=tollTestFixture($pdo);
$pdo->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255))');$pdo->exec("INSERT INTO customers VALUES(1,'Synthetic sender')");
App\Services\RouteDistanceService::ensureSchema($pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/474_customer_route_toll_vehicle.sql')) as $sql)$pdo->exec($sql);
$sender=['customer_id'=>1,'company'=>'Synthetischer Absender','street'=>'Teststraße 1','zip'=>'1000','city'=>'Teststart','country_code'=>'DE'];
$recipient=['company'=>'Synthetischer Empfänger mit sehr langem Unternehmensnamen','street'=>'Testweg 2','zip'=>'2000','city'=>'Testziel','country_code'=>'NL'];
$query=new ReflectionMethod(App\Services\RouteDistanceService::class,'addressQuery');
foreach([$sender,$recipient] as $a){$full=$query->invoke(null,$a,true);$key=hash('sha256',mb_strtolower($full.'|'.strtolower($a['country_code']),'UTF-8'));$pdo->prepare("INSERT INTO route_distance_geocode_cache(cache_key,query_text,latitude,longitude,created_at,updated_at) VALUES(?,?,48,16,NOW(),NOW())")->execute([$key,$full]);}
$key=hash('sha256','48.000000|16.000000|48.000000|16.000000|https://synthetic-router.invalid|driving-v2-full-geometry');
$pdo->prepare("INSERT INTO route_distance_cache(cache_key,sender_latitude,sender_longitude,recipient_latitude,recipient_longitude,distance_m,duration_s,provider,raw_json,created_at,updated_at) VALUES(?,48,16,48,16,12340,1200,'Synthetic cached route','{}',NOW(),NOW())")->execute([$key]);
file_put_contents($file,json_encode(['database'=>$db,'sender'=>$sender,'recipient'=>$recipient]));echo "Isolated browser fixture prepared.\n";
