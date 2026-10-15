<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}


$db='test_company_footer_gap_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE offer_templates(id INT PRIMARY KEY,pdf_layout_key VARCHAR(30),pdf_cover_layout_json LONGTEXT,updated_at DATETIME); CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(30)); CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT); INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
 $base=['company_line_1'=>'Wenzel Logistics GmbH','company_line_3'=>'Umsatzsteuernummer: TEST | Firmenbuch: TEST','company_font_size_pt'=>8,'company_bottom_mm'=>18,'untouched'=>'retain'];
 $cases=[1=>['daily',$base,1],2=>['annual',$base,1],3=>['daily',$base,2],4=>['daily',array_replace($base,['company_bottom_mm'=>20]),1],5=>['daily',array_replace($base,['company_font_size_pt'=>9]),1],6=>['annual',array_replace($base,['company_line_3'=>'']),1],7=>['daily','bad json',1],8=>['daily',[],1],9=>[null,$base,1],10=>['custom',$base,1],11=>['daily',array_replace($base,['company_line_1'=>'Other Company']),1],12=>['daily',array_diff_key($base,['company_bottom_mm'=>1]),1]];
 $insert=$pdo->prepare("INSERT INTO offer_templates VALUES(?,?,?,'2026-01-01')");
 foreach($cases as $id=>[$kind,$config,$tenant]){ $insert->execute([$id,$kind,is_array($config)?json_encode($config):$config]);$pdo->exec("INSERT INTO tenant_offer_resources VALUES('template',".$id.','.$tenant.')'); }
 $before=$pdo->query('SELECT * FROM offer_templates ORDER BY id')->fetchAll();
 $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/444_offer_company_footer_spacing.sql');$pdo->exec($sql);
 $after=$pdo->query('SELECT * FROM offer_templates ORDER BY id')->fetchAll();
 foreach($before as $i=>$row){$new=$after[$i];if(in_array($row['id'],[1,2,10])){$old=json_decode($row['pdf_cover_layout_json'],true);$old['company_bottom_mm']=18.5;if(json_decode($new['pdf_cover_layout_json'],true)!=$old)throw new RuntimeException('Wrong migrated layout');}elseif($row!==$new)throw new RuntimeException('Unrelated row changed '.$row['id']);}
 $pdo->exec($sql);if($after!==$pdo->query('SELECT * FROM offer_templates ORDER BY id')->fetchAll())throw new RuntimeException('Not repeat-safe');
 echo "PASS: daily, annual, custom template kind; other tenant, explicit settings, disabled/absent/invalid configuration retained; repeat-safe.\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
