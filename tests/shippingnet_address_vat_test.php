<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
use App\Services\ShippingnetAddressComparisonService;

$pdo=shippingnetAddressFixture();
$pdo->exec('CREATE TABLE customer_vat_checks(id INTEGER PRIMARY KEY,customer_id INTEGER,uid_input TEXT,uid_checked TEXT,checked_at TEXT,check_ok INTEGER,is_valid INTEGER,message TEXT,name_match_score INTEGER,address_match_score INTEGER,name_match_status TEXT,address_match_status TEXT,vies_name TEXT,vies_address TEXT,system_name TEXT,system_address TEXT,comparison_summary TEXT)');
$insert=$pdo->prepare('INSERT INTO customer_vat_checks VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$insert->execute([1,1,'ATU12345678','ATU12345678','2026-09-08 10:00:00',1,1,'Valid',100,100,'ok','ok','Old company','Old address','Local old company','Local old address','Old result']);
$insert->execute([2,1,'ATU12345678','ATU12345678','2026-09-09 10:00:00',1,1,'Aktuelle Prüfung',98,72,'ok','warning','Müller GmbH',"Amtliche Straße 1\n8010 Graz,\nÖsterreich",'Müller Logistik GmbH','WeConnect Straße 1','Adressabweichung']);
// A higher ID with an earlier date must not win.
$insert->execute([3,1,'ATU12345678','ATU12345678','2026-09-07 10:00:00',1,1,'Older import',100,100,'ok','ok','Old','Old','Old','Old','']);
$insert->execute([4,2,'ATU87654321','ATU87654321','2026-09-09 11:00:00',0,0,'Service nicht erreichbar',0,0,'unknown','unknown',null,null,'Alpen GmbH','Straße 2','']);
$pdo->exec("INSERT INTO customer_addresses(id,customer_id,label,name) VALUES(5,1,'Lager','Müller Lager')");
$service=new ShippingnetAddressComparisonService($pdo);
$row=['line'=>2,'data'=>['BusinessPartnerNumber'=>'001','_uid'=>'ATU12345678'],'customer_id'=>1,'customer_address_id'=>null,'suggestions'=>[]];
$pdo->exec('PRAGMA query_only=ON');$pdo->queries=[];
$rows=$service->prepare([$row,$row,array_replace($row,['customer_id'=>2])]);
$check=$rows[0]['comparison_target']['vat_check'];
mailSame('2026-09-09 10:00:00',$check['checked_at'],'Latest check uses date before ID');
mailSame(98,$check['name_score'],'Stored name score returned');mailSame(72,$check['address_score'],'Stored address score returned');
mailSame("Amtliche Straße 1\n8010 Graz,\nÖsterreich",$check['vies_address'],'Registry address available for decision');
mailSame('WeConnect Straße 1',$check['system_address'],'Historical compared address available');
mailSame(4,count($pdo->queries),'VAT checks batched, independent of row count');
mailSame('failed',$rows[2]['comparison_target']['vat_check']['status'],'Failed check remains failed');
mailSame(null,$rows[2]['comparison_target']['vat_check']['name_score'],'Unavailable comparison is not zero percent');
$data=$service->customer(1);
mailSame($check,$data['addresses'][0]['vat_check'],'Branch explicitly shows company check, not an invented branch check');
mailSame(null,$service->customer(3)['customer']['vat_check'],'No history is explicit');
$pdo->exec('PRAGMA query_only=OFF');
$insert->execute([5,1,'ATU12345678','ATU12345678','2026-09-09 10:00:00',0,0,'Latest retry failed',0,0,'unknown','unknown',null,null,'Local','Local','']);
mailSame('failed',$service->customer(1)['customer']['vat_check']['status'],'Latest failed attempt wins same-timestamp tie, no older success shown');
$pdo->exec("UPDATE customer_vat_checks SET check_ok=1,is_valid=1,name_match_score=0,name_match_status='critical',address_match_status='unknown' WHERE id=5");
$current=$service->customer(1)['customer']['vat_check'];
mailSame(0,$current['name_score'],'Real zero-percent comparison preserved');
mailSame(null,$current['address_score'],'Unavailable address score stays unavailable despite stored zero');
$pdo->exec('UPDATE customer_vat_checks SET is_valid=0 WHERE id=5');
mailSame('invalid',$service->customer(1)['customer']['vat_check']['status'],'Invalid UID distinguished from technical failure');
mailSame(null,$service->customer(1)['customer']['vat_check']['name_score'],'Invalid UID does not imply usable name comparison');

$target=$rows[0]['comparison_target'];$source=['uid_number'=>'ATU87654321'];
$target['vat_check']['vies_name']='<script>unsafe</script>';
$render=static function(?array $target,array $source):string {$row=['line'=>2,'data'=>[],'status'=>'error','comparison_target'=>$target,'comparison_source'=>array_replace(ShippingnetAddressComparisonService::source([]),$source)];$plan=['simulation'=>true];$job=null;ob_start();require dirname(__DIR__).'/app/Views/shippingnet-addresses/comparison.php';return ob_get_clean();};
$html=$render($target,$source);
mailCheck(str_contains($html,'98 %') && str_contains($html,'72 %'),'Both stored percentages rendered');
mailCheck(str_contains($html,'&lt;script&gt;unsafe&lt;/script&gt;') && !str_contains($html,'<script>unsafe'),'Registry response escaped');
mailCheck(str_contains($html,'sn-vat-uid-warning uk-text-warning">'),'Different current/import UID marked');
mailCheck(str_contains($html,'keine separate Prüfung der Import- oder Niederlassungsadresse'),'Historical scope explicit');
$html=$render($rows[2]['comparison_target'],$source);
mailCheck(str_contains($html,'Prüfung nicht erfolgreich') && str_contains($html,'nicht prüfbar'),'Unavailable scores clearly rendered');
$html=$render($service->customer(3)['customer'],$source);
mailCheck(str_contains($html,'Keine gespeicherte UID-Prüfung vorhanden.'),'Empty history clear');
echo "shippingnet address VAT tests passed\n";

$pdo->exec("UPDATE customer_vat_checks SET uid_checked='RO31306604',vies_address='MUN. CRAIOVA 200010 Straße MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8' WHERE id=5");
mailSame("MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8\n200010 Craiova,\nRumänien",$service->customer(1)['customer']['vat_check']['vies_address'],'Stored Romanian registry address uses checked UID country');
