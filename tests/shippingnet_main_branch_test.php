<?php
declare(strict_types=1);
// Nutzerentscheidungen 21.11.2026: Mehrere SN-Nummern auf einen Kunden – Niederlassung anlegen.
// - Nummer an der Hauptadresse, SN-Adresse (Straße/PLZ/Land) weicht ab → SN-Adresse ist Niederlassung, Hauptadresse unverändert.
// - Gleiche Niederlassungen: die älteste; hat eine davon eine TL-Verbindung → neue Niederlassung.
// - Mehrere SN-Nummern derselben Firma mit gleicher neuer Adresse → eine Niederlassung, alle Nummern daran.
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressSettings;

$pdo=shippingnetAddressFixture();$config=ShippingnetAddressSettings::load($pdo);
$customer=['id'=>138,'name'=>'Profine Austria GmbH','legal_name'=>'profine Austria GmbH','street'=>'Wollsdorf 180','zip'=>'8181','city'=>'St.Ruprecht/Raab','country_code'=>'AT','uid_number'=>'ATU37861006','external_customer_id'=>null];
$branches=[['id'=>33,'customer_id'=>138,'name'=>'profine Austria GmbH - Niederlassung','street'=>'Styriastrasse 15','zip'=>'8042','city'=>'Graz','country_code'=>'AT'],
    ['id'=>1281,'customer_id'=>138,'name'=>'profine Austria GmbH – Graz-St. Peter','street'=>'Styriastraße 15','zip'=>'8042','city'=>'Graz-St. Peter','country_code'=>'AT']];
$mappings=[['id'=>45,'customer_id'=>138,'customer_address_id'=>null,'source_customer_number'=>'13428'],['id'=>7889,'customer_id'=>138,'customer_address_id'=>1281,'source_customer_number'=>'24491']];
$data=static fn(array $replace)=>array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),['ID'=>'A','AddressCountryID'=>'AT','IsCustomer'=>'true','IsSubCarrier'=>'false','_uid'=>'ATU37861006'],$replace);
$r13428=['line'=>3,'raw'=>'','error'=>'','data'=>$data(['BusinessPartnerNumber'=>'13428','AddressName1'=>'Profine Austria GmbH Graz','AddressLine1'=>'Styriastrasse 15','AddressPostalCode'=>'8042','AddressCity'=>'Graz'])];
$r24491=['line'=>2659,'raw'=>'','error'=>'','data'=>$data(['ID'=>'B','BusinessPartnerNumber'=>'24491','AddressName1'=>'Profine Austria GmbH','AddressLine1'=>'Styriastraße 15','AddressPostalCode'=>'8042','AddressCity'=>'Graz-St. Peter'])];
$calc=static fn(array $records,array $state)=>ShippingnetAddressMatcher::calculate($records,$state,$config)['rows'];

// Profine: identical branches, 1281 kept by Translogica → new branch for 13428; 24491 stays at 1281.
$profine=['customers'=>[$customer],'addresses'=>$branches,'mappings'=>$mappings,'leading_branches'=>[1281]];
$rows=$calc([$r13428,$r24491],$profine);
mailSame(['matched','move_new_branch',null,45],[$rows[0]['status'],$rows[0]['action'],$rows[0]['customer_address_id'],$rows[0]['mapping_id']],'Identical branches, one kept by TL: new branch, existing assignment record moves');
mailCheck(str_contains($rows[0]['message'],'neue Niederlassung'),'Reason shown');
mailSame(['sync',1281],[$rows[1]['action'],$rows[1]['customer_address_id']],'24491 stays at its branch');
// Without TL link: the oldest identical branch.
$noTl=$profine;$noTl['leading_branches']=[];
mailSame(['move_branch',33],[($r=$calc([$r13428],$noTl)[0])['action'],$r['customer_address_id']],'Identical branches without TL link: the oldest');
// One matching branch: that one. None: new branch. Main address never changed.
$single=$noTl;$single['addresses']=[$branches[1]];
mailSame(['move_branch',1281],[($r=$calc([$r13428],$single)[0])['action'],$r['customer_address_id']],'Single matching branch is used');
// User decision 23.11.2026: unambiguous assignment wins – a single matching branch is used even with a TL link.
$singleTl=$single;$singleTl['leading_branches']=[1281];
mailSame(['move_branch',1281],[($r=$calc([$r13428],$singleTl)[0])['action'],$r['customer_address_id']],'Single matching branch with TL link is used');
$none=$noTl;$none['addresses']=[];$none['mappings']=[$mappings[0]];
mailSame(['matched','move_new_branch'],[($r=$calc([$r13428],$none)[0])['status'],$r['action']],'No branch: new branch, independent of VIES');
$otherUid=$r13428;$otherUid['data']['_uid']='ATU11111111';
mailSame('error',$calc([$otherUid],$profine)[0]['status'],'Different UID keeps the UID error');
$noUid=$r13428;$noUid['data']['_uid']='';
mailSame('manual',$calc([$noUid],$profine)[0]['status'],'Without SN UID the differing main address stays manual');

// Unassigned numbers with UID at identical branches follow the same rule.
$fresh=['line'=>9,'raw'=>'','error'=>'','data'=>$data(['BusinessPartnerNumber'=>'NEU1','AddressName1'=>'Profine Lager','AddressLine1'=>'Styriastrasse 15','AddressPostalCode'=>'8042','AddressCity'=>'Graz'])];
$freshState=['customers'=>[$customer],'addresses'=>$branches,'mappings'=>[],'leading_branches'=>[]];
mailSame(['auto_assign',33],[($r=$calc([$fresh],$freshState)[0])['action'],$r['customer_address_id']],'UID match at identical branches: the oldest');
$freshState['leading_branches']=[1281];
mailSame(['auto_branch',null],[($r=$calc([$fresh],$freshState)[0])['action'],$r['customer_address_id']],'UID match at identical branches with TL link: new branch');

// Several numbers, same company, same new address: one branch shared by all.
$a=['line'=>20,'raw'=>'','error'=>'','data'=>$data(['ID'=>'X1','BusinessPartnerNumber'=>'X1','AddressName1'=>'Profine Lager Linz','AddressLine1'=>'Hafenstraße 1','AddressPostalCode'=>'4020','AddressCity'=>'Linz'])];
$b=$a;$b['line']=21;$b['data']=array_replace($b['data'],['ID'=>'X2','BusinessPartnerNumber'=>'X2','AddressCity'=>'Linz/Donau']);
$shared=$calc([$a,$b],['customers'=>[$customer],'addresses'=>[],'mappings'=>[],'leading_branches'=>[]]);
mailSame(['matched','matched'],array_column($shared,'status'),'Same new address: no conflict');
mailCheck(($shared[0]['branch_key'] ?? '')!=='' && $shared[0]['branch_key']===($shared[1]['branch_key'] ?? null),'Both rows share one branch key');
$mixed=$b;$mixed['data']['_uid']='';
mailCheck(!isset($calc([$a,$mixed],['customers'=>[$customer],'addresses'=>[],'mappings'=>[],'leading_branches'=>[]])[1]['branch_key']),'Row without UID never joins the shared branch');

// Real run: TL-kept duplicate → new branch for 13428; two new numbers share one branch; main address unchanged.
$pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number) VALUES(138,'K00129','Profine Austria GmbH','profine Austria GmbH','Wollsdorf 180','8181','St.Ruprecht/Raab','AT','ATU37861006')");
$pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,name,street,zip,city,country_code) VALUES(33,138,'branch','profine Austria GmbH - Niederlassung','Styriastrasse 15','8042','Graz','AT'),(1281,138,'branch','profine Austria GmbH – Graz-St. Peter','Styriastraße 15','8042','Graz-St. Peter','AT')");
$pdo->exec("INSERT INTO customer_external_ids(id,source,customer_id,customer_address_id,source_customer_number,is_active) VALUES(45,'shippingnet',138,NULL,'13428',1),(7889,'shippingnet',138,1281,'24491',1),(197,'translogica',138,1281,'208648',1)");
$root=sys_get_temp_dir().'/sn-main-branch-'.bin2hex(random_bytes(5));mkdir($root,0700);
try {
    $headers=[...ShippingnetAddressCsv::HEADERS,'VATID','HasSalesVolumeSince2022'];
    $f=fopen($root.'/profine.csv','wb');fputcsv($f,$headers,';','"','');
    foreach ([$r13428,$r24491,$a,$b] as $r) fputcsv($f,array_map(static fn($k)=>$k==='VATID'?$r['data']['_uid']:($k==='HasSalesVolumeSince2022'?'true':($r['data'][$k] ?? '')),$headers),';','"','');
    fclose($f);touch($root.'/profine.csv',time()-120);
    $before=$pdo->query('SELECT * FROM customers WHERE id=138')->fetch();
    $run=(new ShippingnetAddressImportService($pdo,$root))->run('profine.csv',7);
    mailSame(['move_new_branch','sync','auto_branch','auto_branch'],array_column($run['rows'],'action'),'Real run actions');
    $new=(int)$pdo->query("SELECT customer_address_id FROM customer_external_ids WHERE id=45")->fetchColumn();
    mailCheck(!in_array($new,[0,33,1281],true),'13428 moved to a new branch (same assignment record)');
    mailSame(1281,(int)$pdo->query("SELECT customer_address_id FROM customer_external_ids WHERE source_customer_number='24491'")->fetchColumn(),'24491 unchanged');
    $linz=$pdo->query("SELECT DISTINCT customer_address_id FROM customer_external_ids WHERE source_customer_number IN ('X1','X2')")->fetchAll(PDO::FETCH_COLUMN);
    mailSame(1,count($linz),'X1 and X2 share one new branch');
    mailSame(4,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses WHERE customer_id=138')->fetchColumn(),'Two branches added (Graz new, Linz shared)');
    mailSame(4,(int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE source='shippingnet' AND customer_id=138")->fetchColumn(),'All Shipping.net numbers stay at the company');
    mailSame($before,$pdo->query('SELECT * FROM customers WHERE id=138')->fetch(),'Main address unchanged');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
echo "shippingnet main branch tests passed\n";
