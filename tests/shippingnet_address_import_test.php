<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';
require_once __DIR__.'/support/shippingnet_notification_fake.php';

use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressRepository;
use App\Services\ShippingnetAddressSettings;

require_once __DIR__.'/support/shippingnet_address_bootstrap.php';
$pdo=shippingnetAddressFixture();
$root=sys_get_temp_dir().'/sn-address-test-'.bin2hex(random_bytes(5));mkdir($root,0700);
$service=new ShippingnetAddressImportService($pdo,$root);$repo=new ShippingnetAddressRepository($pdo);$config=ShippingnetAddressSettings::load($pdo);
$row=static fn(array $replace=[]):array=>array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),['ID'=>'A1','BusinessPartnerNumber'=>'001','InternalName'=>'Nur Anzeige','AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Musterstraße 1','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'false','IsSubCarrier'=>'true','HasSalesVolumeSince2022'=>'true'],$replace);
$write=static function(string $name,array $rows,array $extraHeaders=[]) use($root):string {
    $path=$root.'/'.$name;$f=fopen($path,'wb');$headers=[...ShippingnetAddressCsv::HEADERS,'HasSalesVolumeSince2022',...$extraHeaders];fputcsv($f,$headers,';','"','');
    foreach($rows as $row){if(is_string($row))fwrite($f,$row."\n");else fputcsv($f,array_map(static fn($k)=>$row[$k]??'',$headers),';','"','');}fclose($f);touch($path,time()-120);return $path;
};
$dump=static function()use($pdo):array{$out=[];foreach(['customers','customer_addresses','customer_external_ids','shippingnet_address_runs','offer_settings']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t)->fetchAll();return $out;};
try {
    foreach (['older.csv'=>100,'newer-2.csv'=>200,'newer-10.csv'=>200] as $name=>$mtime) {
        file_put_contents($root.'/'.$name,'');touch($root.'/'.$name,$mtime);
    }
    mailSame(['newer-10.csv','newer-2.csv','older.csv'],array_column($service->files(newestFirst: true),'name'),'Picker lists newest files first, with descending natural filename tie-break');
    mailSame(['older.csv','newer-2.csv','newer-10.csv'],array_column($service->files(),'name'),'Automatic import preserves chronological processing');
    foreach (['older.csv','newer-2.csv','newer-10.csv'] as $name) unlink($root.'/'.$name);
    mailSame('Straße',ShippingnetAddressCsv::cleanCsvValue(mb_convert_encoding('Straße','Windows-1252','UTF-8')),'Windows-1252');
    mailSame('Müller Straße',ShippingnetAddressCsv::cleanCsvValue('MÃ¼ller StraÃŸe'),'Reversible mojibake');
    $file=$write('any-name.CSV',[
        $row(),
        $row(['ID'=>'A2','BusinessPartnerNumber'=>'NEW-BRANCH','AddressName1'=>'Alpen Transporte GmbH','AddressPostalCode'=>'6020','AddressCity'=>'Innsbruck']),
        $row(['ID'=>'A3','BusinessPartnerNumber'=>'KST-ACTUAL','AddressName1'=>'Unbekanntes Unternehmen']),
        $row(['ID'=>'A4','BusinessPartnerNumber'=>'ILV','AddressName1'=>'WENZEL ILV intern']),
        'BAD;BROKEN;"unclosed;quote',
        $row(['ID'=>'A5','BusinessPartnerNumber'=>'AFTER','AddressName1'=>'Nach Fehler GmbH']),
        $row(['ID'=>'A6','BusinessPartnerNumber'=>'TEST','AddressCity'=>'Ort']),
        $row(['ID'=>'A7','BusinessPartnerNumber'=>'DUP']),$row(['ID'=>'A8','BusinessPartnerNumber'=>'DUP']),
    ]);
    $before=$dump();$original=hash_file('sha256',$file);$pdo->queries=[];$pdo->exec('PRAGMA query_only=ON');
    $preview=$service->preview('any-name.CSV',[4=>['action'=>'new_customer']]);
    $pdo->exec('PRAGMA query_only=OFF');
    foreach($pdo->queries as$q)mailCheck(!preg_match('/^\s*(INSERT|UPDATE|DELETE|CREATE|ALTER|REPLACE)\b/i',$q),'Simulation must not even attempt writes');
    mailSame($before,$dump(),'Simulation must not change any table');mailSame($original,hash_file('sha256',$file),'Simulation preserves file');mailCheck(!file_exists($root.'/.companies.lock')&&!is_dir($root.'/success'),'Simulation creates no filesystem artifacts');
    mailSame(['matched','branch','manual','excluded','error','manual','error','error','error'],array_column($preview['rows'],'status'),'Row classification and malformed-line isolation');
    mailSame(0,$preview['rows'][0]['is_customer_flag'],'false is information, not exclusion');
    mailSame('new_customer',$preview['rows'][2]['action'],'KST is not excluded and manual choices are simulated');
    mailSame(2,$preview['rows'][1]['suggestions'][0]['customer_id'],'Fuzzy match is suggestion only');
    mailSame(null,$preview['rows'][1]['customer_id'],'Fuzzy never binds');
    $distant=ShippingnetAddressMatcher::suggestions($row(['AddressName1'=>'Alpen Transporte GmbH','AddressPostalCode'=>'1010','AddressCity'=>'Wien']),$repo->snapshot()['customers'],$config);
    mailSame(2,$distant[0]['customer_id'],'A branch in another city is still proposed instead of an apparent new customer');
    mailCheck(!$preview['missing_deferred'],'Readable key in malformed line still allows absence check');mailSame(1,count($preview['missing']),'Absent address reported');
    $result=$service->run('any-name.CSV',7,$original,[3=>['action'=>'new_branch','customer_id'=>2],4=>['action'=>'new_customer']]);
    $savedComparison=json_decode($repo->run($result['id'])['result_json'],true,512,JSON_THROW_ON_ERROR);
    mailSame($result['rows'][0]['csv_data'],$savedComparison['rows'][0]['csv_data'],'Original CSV fields survive persistent import report');
    mailCheck(is_file($root.'/success/'.$result['id'].'-any-name.CSV'),'Individual row errors still go to success');
    mailSame(4,(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),'Only explicitly approved company created');
    mailSame('branch',$pdo->query('SELECT address_type FROM customer_addresses')->fetchColumn(),'Explicit branch type');
    mailSame('ATU12345678',$pdo->query('SELECT uid_number FROM customers WHERE id=1')->fetchColumn(),'Absent UID column preserves known UID');
    mailSame(1,count(array_filter($result['missing'],static fn($m)=>$m['new_missing'])),'First absence notified once');
    $repo->acknowledge(1);mailCheck((bool)$pdo->query('SELECT shippingnet_missing_ack_at FROM customer_external_ids WHERE id=1')->fetchColumn(),'Missing warning can be acknowledged');
    $repeat=$write('another.csv',[$row()]);$again=$service->run('another.csv',7);
    $prior=array_values(array_filter($again['missing'],static fn($m)=>$m['source_customer_number']==='MISSING'))[0];mailCheck(!$prior['new_missing'],'Already missing is not newly notified');
    $return=$write('return.csv',[$row(),$row(['ID'=>'RETURNED','BusinessPartnerNumber'=>'MISSING','AddressName1'=>'Fehlend AG'])]);$service->run('return.csv',7);
    mailSame(null,$pdo->query('SELECT shippingnet_missing_since FROM customer_external_ids WHERE id=1')->fetchColumn(),'Returning number clears absence');
    mailSame(null,$pdo->query('SELECT shippingnet_missing_ack_at FROM customer_external_ids WHERE id=1')->fetchColumn(),'Returning number resets acknowledgment');
    $uid=$write('uid.csv',[$row(['UID'=>'at u87654321'])],['UID']);$service->run('uid.csv',7);
    mailSame('ATU12345678',$pdo->query('SELECT uid_number FROM customers WHERE id=1')->fetchColumn(),'Conflicting UID requires deliberate decision and cannot replace the main identity');
    $emptyUid=$write('empty-uid.csv',[$row()],['UID']);$service->run('empty-uid.csv',7);
    mailSame('ATU12345678',$pdo->query('SELECT uid_number FROM customers WHERE id=1')->fetchColumn(),'Empty UID does not erase existing UID');
    $case=$write('keys.csv',[$row(['BusinessPartnerNumber'=>'1']),$row(['BusinessPartnerNumber'=>'abc']),$row(['BusinessPartnerNumber'=>'ABC'])]);
    $p=$service->preview('keys.csv');mailCheck(!in_array('matched',array_column($p['rows'],'status'),true),'Keys retain leading zeros and case');
    $open=$write('manual.csv',[$row(['ID'=>'MANUAL','BusinessPartnerNumber'=>'MANUAL','AddressName1'=>'Alpen Transporte GmbH','AddressPostalCode'=>'6020','AddressCity'=>'Innsbruck'])]);$run=$service->run('manual.csv',7);
    $service->resolve($run['id'],2,['action'=>'assign','customer_id'=>2],7);
    mailSame(2,(int)$pdo->query("SELECT customer_id FROM customer_external_ids WHERE source_customer_number='MANUAL'")->fetchColumn(),'Open row assigned from stored source data');
    mailThrows(fn()=>$service->resolve($run['id'],2,['action'=>'assign','customer_id'=>3],7),'Keine offene Zeile');
    $dupPath=$root.'/success/'.$run['id'].'-manual.csv';copy($dupPath,$root.'/manual.csv');touch($root.'/manual.csv',time()-120);$before=$dump();$dup=$service->run('manual.csv',7);mailCheck($dup['duplicate'],'Crash/retry deduplicates');mailSame($before,$dump(),'Replay does not repeat business writes');
    file_put_contents($root.'/bad.csv',"not;the;header\n");touch($root.'/bad.csv',time()-120);$bad=$service->run('bad.csv',7);mailCheck(isset($bad['error'])&&is_file($root.'/error/'.$bad['id'].'-bad.csv'),'Fundamentally invalid file archived as error');
    $locked=$write('locked.csv',[$row()]);$lock=fopen($root.'/.companies.lock','c');flock($lock,LOCK_EX);mailThrows(fn()=>$service->run('locked.csv',7),'läuft bereits');flock($lock,LOCK_UN);fclose($lock);
    mailThrows(fn()=>$service->preview('../locked.csv'),'Ungültige');
    $write('stale.csv',[$row()]);mailThrows(fn()=>$service->run('stale.csv',7,str_repeat('0',64)),'seit dem Testlauf geändert');
    $write('rollback.csv',[$row(['BusinessPartnerNumber'=>'ROLLBACK','AddressName1'=>'Rollback GmbH'])]);$before=$dump();$pdo->exec("CREATE TRIGGER reject_mapping BEFORE INSERT ON customer_external_ids WHEN NEW.source_customer_number='ROLLBACK' BEGIN SELECT RAISE(ABORT,'rollback marker'); END");
    mailThrows(fn()=>$service->run('rollback.csv',7,'',[2=>['action'=>'new_customer']]),'rollback marker');mailSame($before,$dump(),'A failed mapping rolls back customer, numbering and report');mailCheck(is_file($root.'/rollback.csv'),'Transient DB errors keep source for retry');
    mailSame('disabled',$service->scan()['status'],'Cron starts disabled');
    mailThrows(fn()=>ShippingnetAddressSettings::save($pdo,['recipients'=>'invalid']),'Ungültige');
    // Cron can simulate several files without persisting a run or moving a source.
    $pdo->exec('DROP TRIGGER reject_mapping');
    $before=$dump();$pdo->exec('PRAGMA query_only=ON');$simulated=$service->scan(true);$pdo->exec('PRAGMA query_only=OFF');
    mailSame($before,$dump(),'Cron simulation stays read-only across multiple files');mailCheck(count($simulated['results'])>=3,'Variable filenames scanned independently');
    $badUid=$write('conflict-uid.csv',[$row(['UID'=>'ATU12345678','VATID'=>'ATU87654321'])],['UID','VATID']);
    mailSame('error',$service->preview('conflict-uid.csv')['rows'][0]['status'],'Conflicting optional UID columns are errors');
    $state=$repo->snapshot();$state['mappings'][]=['id'=>999,'source_customer_number'=>'SECOND','customer_id'=>1,'customer_address_id'=>null];
    $two=$write('two-targets.csv',[$row(),$row(['BusinessPartnerNumber'=>'SECOND','ID'=>'OTHER'])]);
    $twoPlan=ShippingnetAddressMatcher::calculate(iterator_to_array(ShippingnetAddressCsv::rows($two)),$state,$config);
    mailSame(['error','error'],array_column($twoPlan['rows'],'status'),'Distinct numbers cannot silently merge/overwrite one address');
    App\Services\OfferSettingStore::save($pdo,'offer_mail_from_email','sender@example.test');
    ShippingnetAddressSettings::save($pdo,['recipients'=>'operations@example.test','excluded_prefixes'=>'WENZEL ILV','cron_enabled'=>1]);
    $config=ShippingnetAddressSettings::load($pdo);
    App\Services\ShippingnetAddressNotificationService::send($pdo,$result['id'],$config);
    mailSame(1,count(App\Services\MailDeliveryService::$calls),'One configured summary');
    mailSame('operations@example.test',App\Services\MailDeliveryService::$calls[0][0],'Recipient comes only from company settings');
    mailCheck(str_contains(App\Services\MailDeliveryService::$calls[0][2],'Erstmals in der Importdatei fehlende Kundennummern: 1'),'First absence is summarized');
    App\Services\ShippingnetAddressNotificationService::send($pdo,$result['id'],$config);
    mailSame(1,count(App\Services\MailDeliveryService::$calls),'Already sent summary is not sent again');
    App\Services\ShippingnetAddressNotificationService::send($pdo,$again['id'],$config);
    mailCheck(str_contains(App\Services\MailDeliveryService::$calls[1][2],'Erstmals in der Importdatei fehlende Kundennummern: 2'),'Only newly missing branch/company numbers are included');
    mailCheck(!str_contains(App\Services\MailDeliveryService::$calls[1][2],'MISSING'),'Previously missing address omitted from repeated summary');
    App\Services\MailDeliveryService::$succeed=false;
    App\Services\ShippingnetAddressNotificationService::send($pdo,$bad['id'],$config);
    mailSame('failed',$repo->run($bad['id'])['notification_status'],'Mail failures stay visible without rolling back an import');
    $legacy=file_get_contents(dirname(__DIR__).'/app/Services/CustomerExternalMappingService.php');mailCheck(!str_contains($legacy,'revenue_facts'),'Other customer editors also cannot write revenue facts');
    echo "shippingnet address import tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as$entry){$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
