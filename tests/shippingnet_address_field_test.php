<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressQueue;
use App\Services\ShippingnetAddressFieldService;

$pdo=shippingnetAddressFixture();$root=sys_get_temp_dir().'/sn-field-'.bin2hex(random_bytes(5));mkdir($root,0700);
$pdo->exec("UPDATE customers SET external_customer_id=NULL,street='WeConnect Straße 1',phone='KEEP',email='keep@example.test' WHERE id=1");
$pdo->exec("INSERT INTO customer_addresses(id,customer_id,name,street,zip,city,country_code) VALUES(5,1,'Lager','Lagerstraße 5','8020','Graz','AT'),(6,2,'Andere Firma','Andere Straße','6000','Innsbruck','AT')");
$file=$root.'/source.csv';$stream=fopen($file,'wb');$headers=[...ShippingnetAddressCsv::HEADERS,'VATID'];fputcsv($stream,$headers,';','"','');
$data=array_replace(array_fill_keys($headers,''),['ID'=>'ADDRESS-NEW','BusinessPartnerNumber'=>'8096','AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Importstraße 7','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'true','IsSubCarrier'=>'false','VATID'=>'ATU87654321']);
foreach ([$data,array_replace($data,['ID'=>'BLANK','BusinessPartnerNumber'=>'BLANK','AddressLine1'=>'']),array_replace($data,['ID'=>'BAD','BusinessPartnerNumber'=>'BAD','AddressCountryID'=>''])] as $source) fputcsv($stream,array_values($source),';','"','');fclose($stream);
try {
    $queue=new ShippingnetAddressQueue($pdo,$root.'/queue',$root);$job=$queue->enqueue('preview','source.csv',7);$queue->processNext();
    $service=new ShippingnetAddressFieldService($pdo,$root.'/queue',$root);
    $input=['job_id'=>$job['id'],'line'=>2,'customer_id'=>1,'address_id'=>0,'field'=>'shippingnet_number','expected'=>''];
    $before=$pdo->query('SELECT * FROM customers WHERE id=1')->fetch();
    $result=$service->apply($input+['value'=>'FORGED'],7);
    mailSame('8096',$result['after']['shippingnet_number'],'Value comes from server-owned CSV, not posted value');
    mailSame($before,$pdo->query('SELECT * FROM customers WHERE id=1')->fetch(),'Number adoption leaves every company field unchanged');
    mailSame(1,(int)$pdo->query("SELECT customer_id FROM customer_external_ids WHERE source_customer_number='8096'")->fetchColumn(),'Number linked to chosen company');
    mailCheck($result['record_id']>0,'Mapping ID available for audit');
    mailThrows(fn()=>$service->apply($input,7),'inzwischen geändert');
    mailThrows(fn()=>$service->apply(array_replace($input,['customer_id'=>2]),7),'anderen Adresse');
    mailThrows(fn()=>$service->apply(array_replace($input,['address_id'=>6,'field'=>'street','expected'=>'Andere Straße']),7),'Zieladresse');
    mailThrows(fn()=>$service->apply(array_replace($input,['field'=>'street','expected'=>'stale']),7),'inzwischen geändert');
    mailThrows(fn()=>$service->apply(array_replace($input,['field'=>'street','expected'=>'WeConnect Straße 1','line'=>3]),7),'Leere Importwerte');
    mailThrows(fn()=>$service->apply(array_replace($input,['line'=>4]),7),'Fehlerhafte');
    mailThrows(fn()=>$service->apply(array_replace($input,['field'=>'external_customer_id']),7),'Dieses Feld');
    mailThrows(fn()=>$service->apply(array_replace($input,['line'=>999]),7),'nicht gefunden');
    $service->apply(array_replace($input,['field'=>'street','expected'=>'WeConnect Straße 1']),7);
    $after=$pdo->query('SELECT * FROM customers WHERE id=1')->fetch();
    mailSame('Importstraße 7',$after['street'],'Only selected street adopted');
    foreach (['name','zip','city','country_code','uid_number','phone','email'] as $key) mailSame($before[$key],$after[$key],'Other field preserved: '.$key);
    $branchBefore=$pdo->query('SELECT * FROM customer_addresses WHERE id=5')->fetch();
    $service->apply(array_replace($input,['field'=>'street','address_id'=>5,'expected'=>'Lagerstraße 5']),7);
    mailSame('Importstraße 7',$pdo->query('SELECT street FROM customer_addresses WHERE id=5')->fetchColumn(),'Chosen branch field updated');
    $service->apply(array_replace($input,['field'=>'uid_number','address_id'=>5,'expected'=>'ATU12345678']),7);
    mailSame('ATU87654321',$pdo->query('SELECT uid_number FROM customers WHERE id=1')->fetchColumn(),'Company UID explicitly adopted for branch comparison');
    mailSame($branchBefore['name'],$pdo->query('SELECT name FROM customer_addresses WHERE id=5')->fetchColumn(),'UID action does not modify branch name');
    $pdo->exec("CREATE TRIGGER reject_field BEFORE UPDATE ON customers BEGIN SELECT RAISE(ABORT,'rollback field'); END");
    mailThrows(fn()=>$service->apply(array_replace($input,['field'=>'city','expected'=>'Graz']),7),'rollback field');mailCheck(!$pdo->inTransaction(),'Field error rolls back');$pdo->exec('DROP TRIGGER reject_field');
    $lock=fopen($root.'/.companies.lock','c');flock($lock,LOCK_EX);mailThrows(fn()=>$service->apply($input,7),'Abgleich läuft');flock($lock,LOCK_UN);fclose($lock);
    $contents=file_get_contents($file);file_put_contents($file,$contents."\n");mailThrows(fn()=>$service->apply($input,7),'Importdatei wurde geändert');file_put_contents($file,$contents);
    $row=$queue->previewRow($job['id'],2);
    $stmt=$pdo->prepare("INSERT INTO shippingnet_address_runs(filename,sha256,status,result_json) VALUES(?,?,'completed',?)");
    $stmt->execute(['old.csv','old',json_encode(['rows'=>[$row]])]);$old=(int)$pdo->lastInsertId();
    $stmt->execute(['latest.csv','new',json_encode(['rows'=>[$row]])]);$latest=(int)$pdo->lastInsertId();
    $runInput=array_replace($input,['job_id'=>'','run_id'=>$old,'field'=>'name','expected'=>$before['name']]);
    mailThrows(fn()=>$service->apply($runInput,7),'neuesten Abgleich');
    $service->apply(array_replace($runInput,['run_id'=>$latest]),7);
    mailSame($data['AddressName1'],$pdo->query('SELECT name FROM customers WHERE id=1')->fetchColumn(),'Stored report also supplies trusted field value');
    echo "shippingnet address field tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
