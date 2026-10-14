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


$db='test_cover_separator_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
function check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(30));
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT);
 CREATE TABLE offer_templates(id INT PRIMARY KEY,pdf_layout_key VARCHAR(20),pdf_cover_layout_json LONGTEXT,updated_at DATETIME);
 INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
 $old='Umsatzsteuernummer: ATU 46153102 Firmenbuch: FN 169060v Gericht: LG für ZRS Graz';$new='Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz';
 $q=$pdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?)');
 foreach([1,2,3,4,5,6,7,8,9] as $id){
  $text=match($id){4=>'Individueller Text',5=>'',6=>$new,8=>strtolower($old),default=>$old};
  $json=$id===9?'invalid json':json_encode(['company_line_1'=>'Wenzel Logistics GmbH','company_line_3'=>$text,'left_mm'=>27],JSON_UNESCAPED_UNICODE);
  $q->execute([$id,$id===2?'annual':'daily',$json,'2020-01-01 00:00:00']);
  if($id!==7)$pdo->exec("INSERT INTO tenant_offer_resources VALUES('template',$id,".($id===3?2:1).")");
 }
 $rows=fn()=>$pdo->query('SELECT * FROM offer_templates ORDER BY id')->fetchAll();$before=$rows();
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/426_daily_cover_company_separators.sql');
 $pdo->exec($migration);$after=$rows();
 check(array_slice($before,1)===array_slice($after,1),'Unrelated/custom/invalid rows changed');
 $expected=json_decode($before[0]['pdf_cover_layout_json'],true);$expected['company_line_3']=$new;
 check(json_decode($after[0]['pdf_cover_layout_json'],true)===$expected,'Wrong correction or other field changed');
 $pdo->exec($migration);check($rows()===$after,'Not repeat safe');
 echo "PASS: exact correction, preserved template/tenant/custom/empty/case/invalid/unowned rows and unrelated values, repeat safe.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
