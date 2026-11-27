<?php
declare(strict_types=1);
// Nutzerentscheidungen 20.11.2026: VIES-Unternehmensname in Kundenname und Rechtlichen Namen übernehmen, wenn eindeutig
// (UID gültig, genau ein Unternehmen mit der UID, Hauptadresse = VIES-Adresse); nur Groß-/Kleinschreibung anders → bleibt;
// aktive Translogica-Zuordnung → Name bleibt; Abfrage im echten Lauf für alle zugeordneten Unternehmen.
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Core\Audit;
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetViesNameService;

$fixture=static function(): ShippingnetAddressTestPdo {
    $pdo=shippingnetAddressFixture();
    $pdo->exec("UPDATE customers SET name='Legero',legal_name='Legero',street='Legero-United-Straße 4',zip='8073',city='Feldkirchen b.Graz',country_code='AT',uid_number='ATU27497900' WHERE id=1");
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number) VALUES(4,'K004','tl kunde','tl kunde','Ring 1','1010','Wien','AT','ATU11111111'),(5,'K005','Doppelt A','Doppelt A','Gasse 1','8010','Graz','AT','ATU22222222'),(6,'K006','Doppelt B','Doppelt B','Gasse 2','8010','Graz','AT','ATU 22222222'),(7,'K007','beispiel gmbh','beispiel gmbh','Platz 1','8010','Graz','AT','ATU33333333'),(8,'K008','Anders GmbH','Anders GmbH','Weg 9','8010','Graz','AT','ATU44444444')");
    $pdo->exec("INSERT INTO customer_external_ids(source,customer_id,source_customer_number,is_active) VALUES('translogica',4,'200019',1),('translogica',7,'OLD',0)");
    return $pdo;
};
$registry=['ATU27497900'=>['LEGERO Schuhfabrik Gesellschaft m.b.H.','Legero-United-Straße 4 AT-8073 Feldkirchen b.Graz'],'ATU11111111'=>['TL KUNDE GMBH','Ring 1 AT-1010 Wien'],
    'ATU22222222'=>['DOPPELT GMBH','Gasse 1 AT-8010 Graz'],'ATU33333333'=>['BEISPIEL GMBH','Platz 1 AT-8010 Graz'],'ATU44444444'=>['ANDERS GMBH','Andere Straße 5 AT-8020 Graz']];
$calls=[];
$http=static function(string $method,string $url,array $headers,string $body)use(&$calls,$registry):array {
    preg_match('#<urn:countryCode>(\w+)</urn:countryCode>.*<urn:vatNumber>(\w+)</urn:vatNumber>#s',$body,$m);$uid=$m[1].$m[2];$calls[]=$uid;
    [$name,$address]=$registry[$uid];
    return ['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><name>'.htmlspecialchars($name).'</name><address>'.htmlspecialchars($address).'</address>'];
};
$stored=[];$store=static function(PDO $pdo,int $customerId,string $uid,array $vies,int $runId)use(&$stored):void {$stored[]=[$customerId,$uid,$runId];};

$pdo=$fixture();Audit::$events=[];
$results=(new ShippingnetViesNameService($pdo,$http,$store))->apply([1,4,5,6,7,8,1],7,99);
$customer=$pdo->query('SELECT name,legal_name FROM customers WHERE id=1')->fetch();
mailSame(['name'=>'LEGERO Schuhfabrik Gesellschaft m.b.H.','legal_name'=>'LEGERO Schuhfabrik Gesellschaft m.b.H.'],$customer,'Unambiguous case: VIES name in Kundenname and Rechtlicher Name');
mailSame('adopted',$results[1]['status'],'Adoption reported');mailCheck(str_contains($results[1]['message'],'„Legero“ → „LEGERO Schuhfabrik Gesellschaft m.b.H.“'),'Report names old and new value');
mailSame('translogica',$results[4]['status'],'Active Translogica assignment keeps WeConnect name');
mailSame('tl kunde',$pdo->query('SELECT name FROM customers WHERE id=4')->fetchColumn(),'Translogica company unchanged');
mailCheck(!in_array('ATU11111111',$calls,true),'Translogica company is not queried');
mailCheck(!isset($results[5]) && !isset($results[6]) && !in_array('ATU22222222',$calls,true),'UID on several companies is ambiguous: no query, no change');
mailSame('unchanged',$results[7]['status'],'Only upper/lower case differs: WeConnect spelling kept (inactive TL assignment does not count)');
mailSame('beispiel gmbh',$pdo->query('SELECT name FROM customers WHERE id=7')->fetchColumn(),'Spelling kept');
mailSame('skipped',$results[8]['status'],'VIES address differs from main address: not unambiguous');
mailSame('Anders GmbH',$pdo->query('SELECT name FROM customers WHERE id=8')->fetchColumn(),'Name kept when address differs');
mailSame(['ATU27497900','ATU33333333','ATU44444444'],$calls,'One query per company, duplicates removed');
mailSame([[1,'ATU27497900',99],[7,'ATU33333333',99],[8,'ATU44444444',99]],$stored,'Checks stored as UID checks of the run');
mailSame(1,count(array_filter(Audit::$events,static fn($e)=>$e[0]==='shippingnet.vies_name_adopted')),'Change audited');

$down=(new ShippingnetViesNameService($fixture(),static fn()=>['ok'=>false,'http_code'=>503,'body'=>''],$store))->apply([1],7,1);
mailSame('unavailable',$down[1]['status'],'VIES outage keeps name');mailCheck(str_contains($down[1]['message'],'nicht erreichbar'),'Outage reported');
mailSame([],(new ShippingnetViesNameService($fixture()))->apply([1],7,1),'Local test installation never calls VIES without injected transport');

// Real run: messages in the stored report, file archived, name adopted after commit.
$pdo=$fixture();$root=sys_get_temp_dir().'/sn-vies-name-'.bin2hex(random_bytes(5));mkdir($root,0700);
try {
    $headers=[...ShippingnetAddressCsv::HEADERS,'VATID','HasSalesVolumeSince2022'];
    $data=array_replace(array_fill_keys($headers,''),['ID'=>'A1','BusinessPartnerNumber'=>'3512','AddressName1'=>'Legero','AddressLine1'=>'Legero-United-Straße 4','AddressPostalCode'=>'8073','AddressCity'=>'Feldkirchen bei Graz','AddressCountryID'=>'AT','IsCustomer'=>'true','IsSubCarrier'=>'false','VATID'=>'ATU27497900','HasSalesVolumeSince2022'=>'true']);
    $f=fopen($root.'/run.csv','wb');fputcsv($f,$headers,';','"','');fputcsv($f,array_values($data),';','"','');fclose($f);touch($root.'/run.csv',time()-120);
    $pdo->exec("UPDATE customers SET external_customer_id=NULL WHERE id=1");
    $run=(new ShippingnetAddressImportService($pdo,$root,new ShippingnetViesNameService($pdo,$http,$store)))->run('run.csv',7);
    mailSame(['matched','auto_assign',null],[$run['rows'][0]['status'],$run['rows'][0]['action'],$run['rows'][0]['customer_address_id']],'Legero: "bei Graz" vs "b.Graz" is the main address (street + PLZ + country)');
    mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'No branch created');
    mailCheck(str_contains($run['rows'][0]['message'],'VIES-Unternehmensname übernommen'),'Row message names the adoption');
    $saved=json_decode((string)$pdo->query('SELECT result_json FROM shippingnet_address_runs WHERE id='.(int)$run['id'])->fetchColumn(),true);
    mailCheck(str_contains($saved['rows'][0]['message'],'VIES-Unternehmensname übernommen'),'Stored report updated');mailSame(1,$saved['vies_names_adopted'],'Adoption count stored');
    mailSame('LEGERO Schuhfabrik Gesellschaft m.b.H.',$pdo->query('SELECT legal_name FROM customers WHERE id=1')->fetchColumn(),'Name adopted in real run');
    mailCheck(count(glob($root.'/success/*-run.csv') ?: [])===1,'File archived as success');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
echo "shippingnet VIES name tests passed\n";
