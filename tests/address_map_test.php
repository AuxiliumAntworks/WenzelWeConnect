<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\AddressMapService;
use App\Services\PostalMapService;
$service=new AddressMapService();
if(class_exists(ResourceBundle::class))portalCheck(AddressMapService::country('Russland')==='RU' && AddressMapService::country('China')==='CN','International country names');
$rows=$service->parse("Ort\tLand\tPLZ\tName\nWien\tÖsterreich\t1010\tZentrale\nMünchen\tDE\t80331\tLager\nGraz\t\t8010\tBüro");
portalCheck(array_column($rows,'country_code')===['AT','DE','AT'],'Mixed countries override default per row');
portalCheck($rows[0]['label']==='Zentrale' && $rows[0]['zip']==='1010','Header order');
portalCheck($service->parse("01067\tDresden\tDE")[0]['zip']==='01067','Leading zero preserved');
portalCheck($service->parse("DE\t01067\tDresden")[0]['country_code']==='DE','Country first');
portalCheck($service->parse("PLZ;Ort;Land\n80331;München;Deutschland")[0]['country_code']==='DE','Semicolon and names');
portalCheck($service->parse("PLZ,Ort,Land\n1010,\"Wien, Innere Stadt\",AT")[0]['city']==='Wien, Innere Stadt','Quoted CSV');
portalCheck($service->parse("1010 Wien")[0]['city']==='Wien','Plain text');
portalCheck($service->parse("PLZ\tOrt\tLand\n1010\tWien\tUnknown country")[0]['status']==='invalid','Unknown country not assigned to default');
portalCheck($service->parse("PLZ\tOrt\n\tWien")[0]['status']==='invalid','Missing zip retained as error');
portalReject(fn()=>$service->parse(str_repeat("1010\tWien\n",10001)));
$pdo=portalFixture();foreach(['street','zip','city','country_code'] as $col)$pdo->exec('ALTER TABLE customers ADD COLUMN '.$col.' TEXT');
$pdo->exec("UPDATE customers SET zip='1010',city='Wien',country_code='AT' WHERE id=1");
$pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,deleted_at TEXT)');
for($i=1;$i<=75;$i++)$pdo->exec("INSERT INTO customer_addresses VALUES($i,1,'loading','Ladestelle $i','','80331','München','DE',NULL)");
$pdo->exec("INSERT INTO customer_addresses VALUES(76,2,'branch','Fremder Kunde','','1010','Wien','AT',NULL)");
portalCheck(count($service->customer($pdo,1))===76,'All addresses, no old search limit; no other customer');
$dir=sys_get_temp_dir().'/address-map-test-'.bin2hex(random_bytes(5));mkdir($dir);
file_put_contents($dir.'/AT.txt',"AT\t1010\tWien, Innere Stadt\t\t\t\t\t\t\t48.2085\t16.3721\t1\nAT\t9999\tDorf\t\t\t\t\t\t\t47\t15\t4\nAT\t9999\tDorf\t\t\t\t\t\t\t48\t16\t4\n");
try{
 $geo=new PostalMapService($dir);
 $result=$geo->locate('AT',$service->parse("1010\tWIEN\n1010\tGraz\n9999\tDorf\n8888\tFehlt"));
 portalCheck(array_column($result,'status')===['located','not_found','ambiguous','not_found'],'Accurate local lookup and explicit conflicts');
 portalCheck($result[0]['lat']===48.2085,'Correct marker position');
 portalCheck(PostalMapService::postal('SW1A 1AA','GB')==='SW1A','GB district');
 portalCheck(PostalMapService::postal('DE-01067','DE')==='01067','Country prefix, leading zero');
}finally{unlink($dir.'/AT.txt');rmdir($dir);}
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
foreach(['index','customers','prepare','locate'] as $action)portalCheck(str_contains($routes,"AddressMapController::class, '$action'], 'customers.view'"),'Explicit permission '.$action);
echo "address map parser, customer scope and postal lookup tests passed\n";
