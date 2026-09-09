<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
use App\Services\ShippingnetAddressComparisonService;

$pdo=shippingnetAddressFixture();
$pdo->exec("UPDATE customers SET street='WeConnect Straße 1' WHERE id=1");
$pdo->exec("INSERT INTO customer_addresses(id,customer_id,label,name,street,zip,city,country_code) VALUES(5,1,'Lager West','Müller Lager','Lagerstraße 5','8020','Graz','AT'),(6,2,'Fremdes Lager','Andere Firma','Andere Straße','6000','Innsbruck','AT')");
$row=['line'=>2,'data'=>['AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Importstraße 7','AddressPostalCode'=>'8010','AddressCity'=>'Graz','AddressCountryID'=>'AT','_uid'=>'ATU12345678'],'customer_id'=>null,'customer_address_id'=>null,'suggestions'=>[['customer_id'=>1]]];
$service=new ShippingnetAddressComparisonService($pdo);
$pdo->exec('PRAGMA query_only=ON');$pdo->queries=[];
$rows=$service->prepare([$row,array_replace($row,['customer_id'=>1,'customer_address_id'=>5]),array_replace($row,['customer_id'=>1,'customer_address_id'=>6])]);
mailSame('Importstraße 7',$rows[0]['comparison_source']['street'],'Import address remains intact');
mailSame('WeConnect Straße 1',$rows[0]['comparison_target']['fields']['street'],'First suggestion compared with actual main address');
mailSame(true,$rows[0]['comparison_suggestion'],'Suggestion is explicitly not an assignment');
mailSame(null,$rows[0]['customer_id'],'Displaying suggestion does not assign it');
mailSame('Lagerstraße 5',$rows[1]['comparison_target']['fields']['street'],'Assigned branch compared instead of main address');
mailSame('ATU12345678',$rows[1]['comparison_target']['fields']['uid_number'],'Company UID is explicit comparison context');
mailSame(null,$rows[2]['comparison_target'],'Foreign branch cannot be shown as selected company address');
mailSame(2,count($pdo->queries),'Initial comparisons batch customers and selected addresses');
$data=$service->customer(1);mailSame(1,count($data['addresses']),'Only selected company branches returned');mailSame(5,$data['addresses'][0]['address_id'],'Correct branch ID');
mailThrows(fn()=>$service->customer(999),'nicht gefunden');
mailCheck(ShippingnetAddressComparisonService::differs('Straße 1','Straße 2'),'Different street marked');
mailCheck(!ShippingnetAddressComparisonService::differs(' Straße  1 ','Straße 1'),'Whitespace alone is not an address difference');
$pdo->exec('PRAGMA query_only=OFF');$pdo->exec("UPDATE customers SET street='Aktualisierte Straße' WHERE id=1");
mailSame('Aktualisierte Straße',$service->prepare([$row])[0]['comparison_target']['fields']['street'],'Comparison reflects current WeConnect data');
echo "shippingnet address comparison tests passed\n";
