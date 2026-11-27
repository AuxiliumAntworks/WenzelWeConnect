<?php
declare(strict_types=1);
// Nutzerauftrag 20.11.2026: Nur Unternehmen mit HasSalesVolumeSince2022 = true neu einlesen; bestehende Zuordnungen weiter aktualisieren.
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressSettings;

$column=ShippingnetAddressMatcher::SALES_VOLUME_COLUMN;
mailSame('HasSalesVolumeSince2022',$column,'Column name as delivered by Shipping.net');

// Settings: default on, explicit off persists, unchecked checkbox saves off.
$pdo=shippingnetAddressFixture();
mailSame(true,ShippingnetAddressSettings::load($pdo)['sales_volume_only'],'Filter active by default');
ShippingnetAddressSettings::save($pdo,['recipients'=>'','excluded_prefixes'=>'WENZEL ILV']);
mailSame(false,ShippingnetAddressSettings::load($pdo)['sales_volume_only'],'Unchecked checkbox stores filter off');
ShippingnetAddressSettings::save($pdo,['recipients'=>'','excluded_prefixes'=>'WENZEL ILV','sales_volume_only'=>'1']);
mailSame(true,ShippingnetAddressSettings::load($pdo)['sales_volume_only'],'Checked checkbox stores filter on');

// Matcher: duplicate identity in Shipping.net (same UID/name/address, two numbers) is resolved by the filter.
$company=['id'=>1,'name'=>'Beispiel Anlagenbau GmbH','street'=>'Musterplatz 1','zip'=>'3300','city'=>'Amstetten','country_code'=>'AT','uid_number'=>'ATU12345678','external_customer_id'=>null];
$state=['customers'=>[$company],'addresses'=>[],'mappings'=>[]];
$data=array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),['ID'=>'ADDR','AddressName1'=>$company['name'],'AddressLine1'=>$company['street'],'AddressPostalCode'=>$company['zip'],'AddressCity'=>$company['city'],'AddressCountryID'=>'AT','IsCustomer'=>'true','IsSubCarrier'=>'false','_uid'=>$company['uid_number']]);
$records=[
    ['line'=>2,'data'=>array_replace($data,['BusinessPartnerNumber'=>'10385',$column=>'false']),'raw'=>'','error'=>''],
    ['line'=>3,'data'=>array_replace($data,['BusinessPartnerNumber'=>'20094',$column=>'true']),'raw'=>'','error'=>''],
];
$events=[];$onPlan=ShippingnetAddressMatcher::calculate($records,$state,['sales_volume_only'=>true]+ShippingnetAddressSettings::load($pdo),[],static function(array $e)use(&$events):void{$events[]=$e;});$on=$onPlan['rows'];
mailSame(['20094'],array_column($on,'number'),'Unlinked number without sales volume is not reported at all');
mailSame('auto_assign',$on[0]['action'],'Remaining number assigned unambiguously');
mailSame(['#10385','#20094'],$onPlan['seen'],'Skipped number still counts as present (no missing warning)');
$matching=array_values(array_filter($events,static fn($e)=>$e['phase']==='matching'));mailSame(2,end($matching)['processed'],'Progress counts skipped rows');
// Format errors are irrelevant without sales volume; duplicates stay errors.
$invalid=[['line'=>2,'data'=>array_replace($data,['BusinessPartnerNumber'=>'9839','_uid'=>'12345',$column=>'false']),'raw'=>'','error'=>''],['line'=>3,'data'=>array_replace($data,['BusinessPartnerNumber'=>'25218','AddressCountryID'=>'',$column=>'false']),'raw'=>'','error'=>'']];
mailSame([],ShippingnetAddressMatcher::calculate($invalid,$state,ShippingnetAddressSettings::load($pdo))['rows'],'Invalid rows without sales volume are skipped, not errors');
mailSame(['error','error'],array_column(ShippingnetAddressMatcher::calculate($invalid,$state,['sales_volume_only'=>false]+ShippingnetAddressSettings::load($pdo))['rows'],'status'),'Filter off still reports format errors');
$dup=[['line'=>2,'data'=>array_replace($data,['BusinessPartnerNumber'=>'3799',$column=>'false']),'raw'=>'','error'=>''],['line'=>3,'data'=>array_replace($data,['BusinessPartnerNumber'=>'3799',$column=>'true']),'raw'=>'','error'=>'']];
mailSame(['error','error'],array_column(ShippingnetAddressMatcher::calculate($dup,$state,ShippingnetAddressSettings::load($pdo))['rows'],'status'),'Duplicate numbers remain errors even without sales volume');
$off=ShippingnetAddressMatcher::calculate($records,$state,['sales_volume_only'=>false]+ShippingnetAddressSettings::load($pdo))['rows'];
mailSame(['auto_assign','auto_assign'],array_column($off,'action'),'Filter off: both numbers of the same company linked');mailSame([true,true],array_column($off,'link_only'),'Filter off: link only');
$noColumn=array_map(static function(array $r)use($column):array {unset($r['data'][$column]);return $r;},$records);
mailSame(2,count(ShippingnetAddressMatcher::calculate($noColumn,$state,ShippingnetAddressSettings::load($pdo))['rows']),'Matcher alone does not filter without column');

// Import preview/run against fixture: 001 = legacy link on customer 1, MISSING = mapping on customer 3.
$root=sys_get_temp_dir().'/sn-sales-'.bin2hex(random_bytes(5));mkdir($root,0700);
$row=static fn(array $replace=[]):array=>array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),['ID'=>'A1','BusinessPartnerNumber'=>'001','AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Musterstraße 1','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'true','IsSubCarrier'=>'false',$column=>'false'],$replace);
$write=static function(string $name,array $rows,bool $withColumn=true)use($root,$column):string {
    $path=$root.'/'.$name;$f=fopen($path,'wb');$headers=$withColumn?[...ShippingnetAddressCsv::HEADERS,$column]:ShippingnetAddressCsv::HEADERS;fputcsv($f,$headers,';','"','');
    foreach($rows as $r) fputcsv($f,array_map(static fn($k)=>$r[$k]??'',$headers),';','"','');fclose($f);touch($path,time()-120);return $path;
};
try {
    $service=new ShippingnetAddressImportService($pdo,$root);
    $write('sales.csv',[
        $row(),
        $row(['ID'=>'A2','BusinessPartnerNumber'=>'MISSING','AddressName1'=>'Fehlend AG','AddressPostalCode'=>'1010','AddressCity'=>'Wien']),
        $row(['ID'=>'A3','BusinessPartnerNumber'=>'NEW-FALSE','AddressName1'=>'Ohne Umsatz GmbH']),
        $row(['ID'=>'A4','BusinessPartnerNumber'=>'NEW-TRUE','AddressName1'=>'Mit Umsatz GmbH','AddressPostalCode'=>'4020','AddressCity'=>'Linz',$column=>' TRUE ']),
        $row(['ID'=>'A5','BusinessPartnerNumber'=>'NEW-BAD','AddressName1'=>'Unklar GmbH',$column=>'ja']),
    ]);
    $pdo->exec('PRAGMA query_only=ON');$preview=$service->preview('sales.csv');$pdo->exec('PRAGMA query_only=OFF');
    $byNumber=[];foreach($preview['rows'] as $r) $byNumber[$r['data']['BusinessPartnerNumber']]=$r;
    mailSame(4,count($byNumber),'Unlinked row without sales volume not reported');mailSame(4,count($preview['rows']),'Report size excludes skipped rows');
    mailSame('sync',$byNumber['001']['action'],'Legacy-linked company without sales volume keeps being updated');
    mailSame('sync',$byNumber['MISSING']['action'],'Mapped company without sales volume keeps being updated');
    mailCheck(!isset($byNumber['NEW-FALSE']),'New company without sales volume hidden');
    mailCheck($byNumber['NEW-TRUE']['status']!=='excluded'&&$byNumber['NEW-TRUE']['status']!=='error','Value is case- and whitespace-insensitive');
    mailSame('error',$byNumber['NEW-BAD']['status'],'Invalid value is a row error');
    mailCheck(str_contains($byNumber['NEW-BAD']['message'],'true oder false'),'Invalid value explained');

    // Missing column with active filter: preview throws, run fails and archives to error/.
    $write('nocol.csv',[$row()],false);
    mailThrows(fn()=>$service->preview('nocol.csv'),'Spalte HasSalesVolumeSince2022 fehlt');
    $before=(int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids')->fetchColumn();
    $failed=$service->run('nocol.csv',7);
    mailCheck(str_contains((string)($failed['error'] ?? ''),'HasSalesVolumeSince2022 fehlt'),'Run reports missing column');
    mailSame('invalid',$pdo->query("SELECT status FROM shippingnet_address_runs WHERE filename='nocol.csv'")->fetchColumn(),'Run logged as invalid');
    mailCheck(!file_exists($root.'/nocol.csv')&&count(glob($root.'/error/*-nocol.csv') ?: [])===1,'File archived to error');
    mailSame($before,(int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids')->fetchColumn(),'No assignments written');

    // Filter switched off: file without column is accepted.
    ShippingnetAddressSettings::save($pdo,['recipients'=>'','excluded_prefixes'=>'WENZEL ILV']);
    $write('nocol-off.csv',[$row()],false);
    mailSame('sync',$service->preview('nocol-off.csv')['rows'][0]['action'],'Filter off accepts file without column');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($root);
}
echo "shippingnet sales volume tests passed\n";
