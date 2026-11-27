<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
use App\Services\ShippingnetDecisionService as Decisions;
use App\Services\ShippingnetAddressMatcher;
$pdo=shippingnetAddressFixture();
$pdo->exec("UPDATE customers SET street='Altstr. 1',phone='Keep phone',email='' WHERE id=1");
$pdo->exec("INSERT INTO customer_external_ids(source,customer_id,source_customer_number,is_active) VALUES('shippingnet',1,'001',1),('shippingnet',1,'SECOND',1)");
$data=array_replace(array_fill_keys(App\Services\ShippingnetAddressCsv::HEADERS,''),['ID'=>'SOURCE','BusinessPartnerNumber'=>'001','AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Altstraße 1','AddressPostalCode'=>'8010','AddressCity'=>'GRAZ','AddressCountryID'=>'AT','AddressName2'=>'Logistik West','AddressName3'=>'Europa','AddressTel1'=>'SN phone','AddressEmail'=>'sn@example.test','_uid'=>'ATU12345678','IsCustomer'=>'true','IsSubCarrier'=>'false']);
$row=['line'=>2,'data'=>$data,'status'=>'manual','number'=>'001','is_customer_flag'=>1,'customer_id'=>1,'customer_address_id'=>null,'mapping_id'=>null,'suggestions'=>[],'action'=>'','error'=>''];
$pdo->prepare("INSERT INTO shippingnet_address_runs(id,status,result_json) VALUES(1,'completed',?)")->execute([json_encode(['rows'=>[$row]])]);
$root=sys_get_temp_dir().'/sn-decision-'.bin2hex(random_bytes(5));mkdir($root);
$service=new Decisions($pdo,null,$root);
$http=static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><name>Müller Logistik Gesellschaft m.b.H.</name><address>Neustraße 2 AT-8020 Graz</address>'];
$input=['run_id'=>1,'line'=>2,'decision'=>'preserve_vies','customer_id'=>1];
try {
    $before=$pdo->query('SELECT * FROM customers WHERE id=1')->fetch();
    $preview=$service->preview($input,$http);
    mailSame($before,$pdo->query('SELECT * FROM customers WHERE id=1')->fetch(),'Preview never writes');
    mailSame(1,count(array_filter($preview['plan']['operations'],static fn($op)=>$op['table']==='customer_addresses')),'Old main and spelling-equivalent SN address create only one branch');
    $result=$service->apply($preview,7);
    mailSame(1,$result['customer_id'],'Existing company retained');
    $main=$pdo->query('SELECT * FROM customers WHERE id=1')->fetch();
    mailSame('Müller Logistik Gesellschaft m.b.H.',$main['legal_name'],'Registry supplies legal name');mailSame('Müller Logistik GmbH',$main['name'],'Internal customer name retained');
    mailSame('Neustraße 2',$main['street'],'VIES becomes main address');mailSame('Logistik West Europa',$main['name_addition'],'SN continuation names fill company supplement');mailSame('Keep phone',$main['phone'],'Existing contact preserved');mailSame('sn@example.test',$main['email'],'Missing contact filled from SN');
    mailSame(null,$main['external_customer_id'],'Legacy main number cleared after branch move');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'No duplicate old/SN branch');
    $branch=$pdo->query('SELECT * FROM customer_addresses')->fetch();mailSame('Altstr. 1',$branch['street'],'Original old address preserved');
    $maps=$pdo->query("SELECT customer_address_id FROM customer_external_ids WHERE customer_id=1")->fetchAll(PDO::FETCH_COLUMN);
    mailSame([(int)$branch['id'],(int)$branch['id']],array_map('intval',$maps),'Both main mappings follow preserved address');
    mailThrows(fn()=>$service->apply($preview,7),'Importquelle geändert');
    // Saved JSON input must never act as an enduring grant to a shared address.
    $addressInput=['run_id'=>1,'line'=>2,'decision'=>'assign','customer_id'=>1,'address_id'=>(int)$branch['id']];
    foreach(['street'=>'Changed after preview','customer_id'=>2] as $field=>$changedValue){
        $addressPreview=$service->preview($addressInput,$http);
        $mappingBefore=$pdo->query('SELECT * FROM customer_external_ids ORDER BY id')->fetchAll();
        $reportBefore=$pdo->query('SELECT result_json FROM shippingnet_address_runs WHERE id=1')->fetchColumn();
        $pdo->prepare('UPDATE customer_addresses SET '.$field.'=? WHERE id=?')->execute([$changedValue,$branch['id']]);
        try {
            mailThrows(fn()=>$service->apply($addressPreview,7),'inzwischen geändert');
            mailSame($mappingBefore,$pdo->query('SELECT * FROM customer_external_ids ORDER BY id')->fetchAll(),'Stale JSON address changed external mappings');
            mailSame($reportBefore,$pdo->query('SELECT result_json FROM shippingnet_address_runs WHERE id=1')->fetchColumn(),'Rejected address decision changed history');
            mailCheck(!$pdo->inTransaction(),'Rejected address decision left transaction open');
        } finally {$pdo->prepare('UPDATE customer_addresses SET '.$field.'=? WHERE id=?')->execute([$branch[$field],$branch['id']]);}
    }
    $missingState=[];foreach(['customers','customer_addresses','customer_external_ids'] as $table)$missingState[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
    $missingState['customer_addresses']=[];
    mailThrows(fn()=>Decisions::plan($row,$addressInput,$missingState,[]),'Zieladresse');

    $repo=new App\Services\ShippingnetAddressRepository($pdo);
    $record=$row;$record['data']['AddressLine1']='Neustraße 2';$record['data']['AddressPostalCode']='8020';
    $record['data']['BusinessPartnerNumber']='MAIN';$record['number']='MAIN';
    $pdo->exec("INSERT INTO customer_external_ids(source,customer_id,source_customer_number,is_active) VALUES('shippingnet',1,'MAIN',1)");
    $record['data']['AddressLine1']='Wrong address 9';
    $match=ShippingnetAddressMatcher::calculate([$record],$repo->snapshot(),['excluded_prefixes'=>[],'name_threshold'=>82,'score_threshold'=>80]);
    // User decision 21.11.2026: a differing Shipping.net address becomes a branch; the main address is never overwritten.
    mailSame(['matched','move_new_branch',null],[$match['rows'][0]['status'],$match['rows'][0]['action'],$match['rows'][0]['customer_address_id']],'Later imports cannot overwrite established main address');
    // Two different locations produce two branches, while an existing branch is reused.
    $state=[];foreach (['customers','customer_addresses','customer_external_ids'] as $table) $state[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
    $third=$row;$third['data']['AddressLine1']='Drittg. 3';
    $registry=['ok'=>true,'valid'=>true,'uid'=>'ATU12345678','name'=>'New name','address_fields'=>['street'=>'Viesgasse 4','zip'=>'8040','city'=>'Graz','country_code'=>'AT']];
    $triple=Decisions::plan($third,$input,$state,$registry);
    mailSame(2,count(array_filter($triple['operations'],static fn($op)=>$op['table']==='customer_addresses')),'Three distinct addresses retain both former main and SN location');
    $reuse=Decisions::plan($row,array_replace($input,['decision'=>'new_branch']),$state,[]);
    mailSame(0,count(array_filter($reuse['operations'],static fn($op)=>$op['table']==='customer_addresses')),'Existing branch reused');
    mailThrows(fn()=>Decisions::plan($row,array_replace($input,['decision'=>'correct_vies']),$state,$registry),'Weitere Shipping.net');
    mailThrows(fn()=>Decisions::plan($row,array_replace($input,['decision'=>'new_vies']),$state,$registry),'UID ist bereits');
    mailThrows(fn()=>Decisions::plan($row,$input,$state,['ok'=>false]),'gültige VIES');
    mailThrows(fn()=>Decisions::plan($row,array_replace($input,['customer_id'=>3]),$state,$registry),'anderen Unternehmen');
    // Fresh source for new-company creation, concurrent-change and rollback checks.
    $new=$row;$new['number']='NEW';$new['data']['BusinessPartnerNumber']='NEW';$new['data']['_uid']='ATU87654321';
    $pdo->prepare('UPDATE shippingnet_address_runs SET result_json=? WHERE id=1')->execute([json_encode(['rows'=>[$new]])]);
    $newInput=['run_id'=>1,'line'=>2,'decision'=>'new_vies'];
    $fresh=$service->preview($newInput,$http);
    $pdo->exec("UPDATE customers SET city='Changed' WHERE id=3");
    mailThrows(fn()=>$service->apply($fresh,7),'inzwischen geändert');
    $fresh=$service->preview($newInput,$http);$expired=$fresh;$expired['expires']=time()-1;mailThrows(fn()=>$service->apply($expired,7),'abgelaufen');
    $pdo->exec("CREATE TRIGGER reject_sn BEFORE INSERT ON customer_external_ids WHEN NEW.source_customer_number='NEW' BEGIN SELECT RAISE(ABORT,'forced failure'); END");
    $count=(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    mailThrows(fn()=>$service->apply($fresh,7),'forced failure');
    mailSame($count,(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),'Failure rolls back customer, branch and numbering');
    $pdo->exec('DROP TRIGGER reject_sn');
    $created=$service->apply($service->preview($newInput,$http),7);
    mailCheck($created['customer_id']>3,'New VIES company created');mailCheck($created['address_id']>0,'Different SN address linked to branch');
    echo "shippingnet decision tests passed\n";
} finally {if (is_file($root.'/.companies.lock')) unlink($root.'/.companies.lock');rmdir($root);}
