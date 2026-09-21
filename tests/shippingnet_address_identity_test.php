<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressSettings;

$pdo=shippingnetAddressFixture();$config=ShippingnetAddressSettings::load($pdo);
$company=['id'=>1,'name'=>'Beispiel Anlagenbau GmbH','street'=>'Musterplatz 1','zip'=>'3300','city'=>'Amstetten','country_code'=>'AT','uid_number'=>'ATU12345678','external_customer_id'=>null];
$state=['customers'=>[$company],'addresses'=>[],'mappings'=>[]];
$data=array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),['ID'=>'ADDR-15','BusinessPartnerNumber'=>'12028','AddressName1'=>$company['name'],'AddressLine1'=>$company['street'],'AddressPostalCode'=>$company['zip'],'AddressCity'=>$company['city'],'AddressCountryID'=>'AT','IsCustomer'=>'true','IsSubCarrier'=>'false','_uid'=>$company['uid_number']]);
$record=['line'=>15,'data'=>$data,'raw'=>'','error'=>''];
$calculate=static fn(array $snapshot,array $replace=[])=>ShippingnetAddressMatcher::calculate([array_replace($record,['data'=>array_replace($data,$replace)])],$snapshot,$config);
$result=$calculate($state);$row=$result['rows'][0];
mailSame('matched',$row['status'],'Exact UID/name/full address automatically assigned');mailSame('auto_assign',$row['action'],'First assignment only links');mailSame(1,$row['customer_id'],'Existing customer chosen');mailSame(null,$row['customer_address_id'],'Main address chosen');
mailCheck(str_contains($row['message'],'identische UID'),'Reason shown in preview');
mailSame('auto_assign',$calculate($state,['AddressName1'=>' BEISPIEL   ANLAGENBAU GMBH ','AddressCity'=>'AMSTETTEN','AddressLine1'=>'MUSTERPLATZ 1'])['rows'][0]['action'],'Case and whitespace ignored');
$legal=$state;$legal['customers'][0]['legal_name']=$company['name'];$legal['customers'][0]['name']='Interner Kurzname';
mailSame('auto_assign',$calculate($legal)['rows'][0]['action'],'Legal name matches independently of internal display name');
$legal['customers'][0]['external_customer_id']='12028';mailSame('sync',$calculate($legal)['rows'][0]['action'],'Display name does not block matching legal name');
$formatted=$state;$formatted['customers'][0]['uid_number']='at u12345678';mailSame('auto_assign',$calculate($formatted)['rows'][0]['action'],'UID canonical form compared');
foreach ([['_uid',''],['AddressLine1',''],['AddressPostalCode',''],['AddressCity',''],['AddressName1','Andere GmbH'],['AddressLine1','Musterplatz 2']] as [$field,$value]) mailCheck($calculate($state,[$field=>$value])['rows'][0]['action']!=='auto_assign','Incomplete or different '.$field.' cannot auto-assign');
mailCheck($calculate($state,['AddressLine1'=>'Musterplatz-1'])['rows'][0]['action']!=='auto_assign','Punctuation is not guessed away');
$otherUid=$state;$otherUid['customers'][0]['uid_number']='ATU87654321';mailCheck($calculate($otherUid)['rows'][0]['action']!=='auto_assign','Different UID blocks identity match');
$duplicate=$state;$duplicate['customers'][]=array_replace($company,['id'=>2]);mailSame('manual',$calculate($duplicate)['rows'][0]['status'],'Duplicate company identity is ambiguous');
$branch=['id'=>8,'customer_id'=>1,'name'=>$company['name'],'street'=>'Lagerstraße 5','zip'=>'8010','city'=>'Graz','country_code'=>'AT'];
$withBranch=$state;$withBranch['addresses'][]=$branch;$withBranch['customers'][0]['external_customer_id']='MAIN-NUMBER';
$branchRow=$calculate($withBranch,['AddressLine1'=>'Lagerstraße 5','AddressPostalCode'=>'8010','AddressCity'=>'Graz'])['rows'][0];
mailSame('auto_assign',$branchRow['action'],'Existing branch uses parent UID and its own complete address');mailSame(8,$branchRow['customer_address_id'],'Existing branch selected without creation');
$sameAddress=$state;$sameAddress['addresses'][]=array_replace($branch,array_intersect_key($company,array_flip(['name','street','zip','city','country_code'])));
mailSame('manual',$calculate($sameAddress)['rows'][0]['status'],'Identical main and additional address are ambiguous');
$conflict=$state;$conflict['mappings'][]=['id'=>7,'customer_id'=>1,'customer_address_id'=>null,'source_customer_number'=>'OTHER'];
mailSame('manual',$calculate($conflict)['rows'][0]['status'],'Different existing target number is not overwritten');
$conflict=$state;$conflict['customers'][0]['external_customer_id']='OTHER';mailSame('manual',$calculate($conflict)['rows'][0]['status'],'Legacy main number conflict also blocks assignment');
$blankMapping=$state;$blankMapping['mappings'][]=['id'=>7,'customer_id'=>1,'customer_address_id'=>null,'source_customer_number'=>''];
mailSame(7,$calculate($blankMapping)['rows'][0]['mapping_id'],'Single mapping without number reused');
$blankMapping['mappings'][]=['id'=>8,'customer_id'=>1,'customer_address_id'=>null,'source_customer_number'=>''];mailSame('manual',$calculate($blankMapping)['rows'][0]['status'],'Multiple blank mappings are not chosen arbitrarily');
$exact=$state;$exact['customers'][0]['external_customer_id']='12028';mailSame('sync',$calculate($exact)['rows'][0]['action'],'Existing number-based behavior keeps priority');
$second=array_replace($record,['line'=>16,'data'=>array_replace($data,['ID'=>'ADDR-16','BusinessPartnerNumber'=>'OTHER'])]);
$double=ShippingnetAddressMatcher::calculate([$record,$second],$state,$config);mailSame(['error','error'],array_column($double['rows'],'status'),'Two incoming numbers cannot claim the same address');
mailSame(['',''],array_column($double['rows'],'action'),'Neither conflicting assignment is persisted');
$duplicateNumber=ShippingnetAddressMatcher::calculate([$record,array_replace($record,['line'=>16])],$state,$config);mailSame(['error','error'],array_column($duplicateNumber['rows'],'status'),'Duplicate CSV numbers remain errors');
mailThrows(fn()=>ShippingnetAddressMatcher::calculate([$record],$state,$config,[15=>['action'=>'new_customer']]),'Vorgemerkte Entscheidung entfernen');

$root=sys_get_temp_dir().'/sn-identity-'.bin2hex(random_bytes(5));mkdir($root,0700);
try {
    $pdo->prepare('UPDATE customers SET external_customer_id=NULL,name=?,street=?,zip=?,city=?,phone=?,email=? WHERE id=1')->execute([$company['name'],$company['street'],$company['zip'],$company['city'],'KEEP PHONE','keep@example.test']);
    $write=static function(string $name,array $source)use($root):void {
        $f=fopen($root.'/'.$name,'wb');$headers=[...ShippingnetAddressCsv::HEADERS,'VATID'];fputcsv($f,$headers,';','"','');
        fputcsv($f,array_map(static fn($key)=>$key==='VATID'?$source['_uid']:($source[$key] ?? ''),$headers),';','"','');fclose($f);touch($root.'/'.$name,time()-120);
    };
    $write('identity.csv',$data);$service=new ShippingnetAddressImportService($pdo,$root);
    $before=$pdo->query('SELECT * FROM customers')->fetchAll();$mappingCount=(int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids')->fetchColumn();
    $pdo->exec('PRAGMA query_only=ON');$preview=$service->preview('identity.csv');$pdo->exec('PRAGMA query_only=OFF');
    mailSame('auto_assign',$preview['rows'][0]['action'],'Repository snapshot supplies UID and full address');
    mailSame($before,$pdo->query('SELECT * FROM customers')->fetchAll(),'Preview leaves customers untouched');
    mailSame($mappingCount,(int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids')->fetchColumn(),'Preview does not add mapping');
    $run=$service->run('identity.csv',7,$preview['sha256']);
    mailSame($before,$pdo->query('SELECT * FROM customers')->fetchAll(),'First automatic link preserves local name, address and contacts');
    mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'No new branch created');
    mailSame(1,(int)$pdo->query("SELECT customer_id FROM customer_external_ids WHERE source_customer_number='12028'")->fetchColumn(),'Shipping.net number stored on correct main address');
    mailCheck(str_contains($run['rows'][0]['message'],'Shipping.net-Kundennummer ergänzt'),'Persisted report retains reason');
    $write('next.csv',$data);mailSame('sync',$service->preview('next.csv')['rows'][0]['action'],'Subsequent runs use exact number mapping');
    $pdo->prepare('INSERT INTO customer_addresses(id,customer_id,name,street,zip,city,country_code) VALUES(?,?,?,?,?,?,?)')->execute([8,1,$branch['name'],$branch['street'],$branch['zip'],$branch['city'],$branch['country_code']]);
    $write('branch.csv',array_replace($data,['ID'=>'BRANCH','BusinessPartnerNumber'=>'BRANCH','AddressLine1'=>$branch['street'],'AddressPostalCode'=>$branch['zip'],'AddressCity'=>$branch['city']]));
    $branchRun=$service->run('branch.csv',7);mailSame(8,$branchRun['rows'][0]['customer_address_id'],'Existing branch linked on real run');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Branch assignment does not duplicate address');
    echo "shippingnet address identity tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
