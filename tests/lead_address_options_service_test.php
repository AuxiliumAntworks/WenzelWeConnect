<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\LeadAddressOptionsService as Addresses;

$pdo=mailFixture();
$pdo->exec('CREATE TABLE freight_countries (country_code TEXT PRIMARY KEY,name TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO freight_countries VALUES('AT','Österreich',1,1),('AX','Åland',0,2)");
$pdo->exec('CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER,is_default INTEGER)');
$pdo->exec("INSERT INTO customer_addresses VALUES(11,1,'branch','Süd','','Nebenstraße 2','8010','Graz','AX',1,1),(12,1,'warehouse','Alt','','Altstraße 3','1010','Wien','AT',0,0),(13,1424,'loading','Wenzel','','Industriestraße 4','8141','Premstätten','AT',1,0)");
// A different global connection must not supply this customer's country labels.
$other=mailFixture();
$other->exec('CREATE TABLE freight_countries (country_code TEXT PRIMARY KEY,name TEXT)');
$other->exec("INSERT INTO freight_countries VALUES('AT','Andere Datenbank')");
$customer=['id'=>1,'street'=>'Hauptstraße 1','zip'=>'8010','city'=>'Graz','country_code'=>'at'];
set_error_handler(static function(int $severity,string $message,string $file,int $line):never { throw new ErrorException($message,0,$severity,$file,$line); });
try {
    $rows=Addresses::forCustomer($pdo,$customer);
    mailSame(2,count($rows),'Main and active branch address available');
    mailSame('Hauptstraße 1, 8010 Graz, Österreich',$rows[0]['formatted'],'PDO reaches country label formatter; UTF-8 preserved');
    mailSame('main-1',$rows[0]['id'],'Main address selection ID retained');
    mailSame(null,$rows[0]['customer_address_id'],'Main address has no subaddress ID');
    mailSame('Niederlassung · Süd',$rows[1]['label'],'Branch label retained');
    mailSame('Nebenstraße 2, 8010 Graz, Åland',$rows[1]['value'],'Inactive country labels remain readable without code suffix');
    mailSame(11,$rows[1]['customer_address_id'],'Inactive and foreign addresses excluded');
    $wenzel=Addresses::forCustomer($pdo,['id'=>1424]);
    mailSame(13,$wenzel[0]['id'],'Wenzel address group uses the same service');
    mailSame('Industriestraße 4, 8141 Premstätten, Österreich',$wenzel[0]['formatted'],'Wenzel address country receives PDO');
    mailSame('ZZ',Addresses::forCustomer($pdo,['country_code'=>'ZZ'])[0]['formatted'],'Unknown country falls back to code');
    mailSame([],Addresses::forCustomer($pdo,[]),'Empty address is omitted');
    mailSame('Andere Datenbank',Addresses::forCustomer($other,['country_code'=>'AT'])[0]['formatted'],'Explicit alternate connection honored');
    mailSame('Straße 9, 1010 Wien, Österreich',Addresses::forCustomer($pdo,['customer_id'=>2,'customer_street'=>'Straße 9','customer_zip'=>'1010','customer_city'=>'Wien','customer_country_code'=>'AT'])[0]['formatted'],'Lead query aliases supported');
} finally { restore_error_handler(); }
$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
mailSame(2,substr_count($controller,'LeadAddressOptionsService::forCustomer($pdo,'),'Both customer and Wenzel groups use the tested service');
mailCheck(!str_contains($controller,'$countryLabel=static function'),'Removed closure cannot omit PDO capture again');
echo "lead address options service test passed\n";
