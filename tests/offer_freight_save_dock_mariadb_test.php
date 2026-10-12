<?php
declare(strict_types=1);
namespace App\Services { function redirect(string $url): never { throw new \ConversionRedirect($url); } final class OfferStructureService { public static function previousBlockId(\PDO $pdo,int $offer,int $block):int{return 119;} public static function nextBlockId(\PDO $pdo,int $offer,int $block):int{return 220;} } }
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
    });
    function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-offerprice';
    check(!is_link($runtime) && fileowner($runtime)===posix_geteuid(), 'Unexpected local instance owner.');
    check(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker.');
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
    check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not an isolated database.');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);

function current_user_id(): int {return 77;}
function orderingAssertSame(mixed $a,mixed $b,string $m):void {if($a!==$b)throw new RuntimeException($m.' '.json_encode([$a,$b]));}
function contactRoleAssert(bool $ok,string $m):void {check($ok,$m);}
function freightPdfInsert(string $table,array $data):void {
 $p=App\Core\Database::pdo();$data+=['created_at'=>'2026-01-01 00:00:00','updated_at'=>'2026-01-01 00:00:00'];
 $p->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')')->execute(array_values($data));
}

final class ConversionRedirect extends RuntimeException {}
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightSaveService as Save;
use App\Services\OfferFreightPdfDataService as Pdf;

    $database='weconnect_offer_price_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED)');
        $pdo->exec('INSERT INTO offers VALUES(10,1),(11,2)');
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY,data_json TEXT)');
        $pdo->exec('INSERT INTO offer_block_instances VALUES(120,NULL),(220,NULL),(320,NULL)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $sql) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (?:freight_tariff_|offer_freight_)/i',ltrim($sql))) { $pdo->exec($sql); }
        }
        $pdo->exec('ALTER TABLE freight_tariff_sets MODIFY tariff_basis VARCHAR(80), ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30), ADD pallet_type_name VARCHAR(255), ADD pallet_length_cm DECIMAL(12,2), ADD pallet_width_cm DECIMAL(12,2), ADD pallet_height_cm DECIMAL(12,2), ADD loading_equipment_code VARCHAR(80), ADD loading_equipment_name VARCHAR(255), ADD max_weight_from_kg DECIMAL(12,2), ADD max_weight_to_kg DECIMAL(12,2), ADD matrix_key VARCHAR(180)');
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3), ADD weight_to_kg DECIMAL(12,3), ADD info_text TEXT');
        $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
        $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180),short_label VARCHAR(80),is_active INT)');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
$p=$pdo;
freightPdfInsert('freight_tariff_sets',['id'=>50,'name'=>'Synthetischer Tarif','pallet_type_code'=>'EUP']);
foreach([[801,1],[802,2]] as [$id,$zone]) {freightPdfInsert('freight_tariff_zones',['id'=>$id,'tariff_set_id'=>50,'zone_number'=>$zone,'zone_name'=>'Zone '.$zone]);}

// A skipped quantity must still determine the factor of the following WP row.
foreach ([[701,1,'1 EUP',10],[702,2,'2 EUP',20],[703,11,'ab 11 EUP',30],[704,0,'WP',40],[705,17,'AB 17 EUP',50]] as [$id,$count,$label,$sort]) {
 freightPdfInsert('freight_tariff_price_rows',['id'=>$id,'tariff_set_id'=>50,'pallet_count'=>$count,'row_label'=>$label,'sort_order'=>$sort]);
 foreach ([801,802] as $zone) { freightPdfInsert('freight_tariff_prices',['id'=>$id*10+$zone,'tariff_set_id'=>50,'price_row_id'=>$id,'zone_id'=>$zone,'net_price'=>$id===702?($zone===801?0:-5.25):120,'currency'=>'EUR']); }
}
foreach ([[10,120],[10,220],[11,320],[10,0]] as [$offer,$block]) { Matrix::materialize($p,$offer,50,$block,77); }
$p->exec("UPDATE offer_freight_tariff_lines SET quantity=3,net_total=ROUND(net_price*3,2) WHERE block_instance_id=120");

$p->exec("ALTER TABLE offers ADD status VARCHAR(40) DEFAULT 'draft'");
$p->exec("ALTER TABLE offer_block_instances ADD offer_id INT, ADD edit_status VARCHAR(20) DEFAULT 'open', ADD updated_by INT, ADD updated_at DATETIME");
$p->exec('UPDATE offer_block_instances SET offer_id=IF(id=320,11,10)');
$p->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20)); CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)); CREATE TABLE user_roles(user_id INT,role_id INT); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(50)); CREATE TABLE role_permissions(role_id INT,permission_id INT)');
$p->exec("INSERT INTO users VALUES(77,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'); INSERT INTO user_roles VALUES(77,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1)");
$_SESSION=['user_id'=>77];
$line=(int)$p->query('SELECT id FROM offer_freight_tariff_lines WHERE block_instance_id=120 LIMIT 1')->fetchColumn();
$foreign=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id<>120 OR block_instance_id IS NULL ORDER BY id')->fetchAll();
$save=function(array $post)use($p):string{$_POST=$post+['action'=>'save_offer_matrix','tariff_set_id'=>50];try{(new Save())->handle($p,10,120,0);}catch(ConversionRedirect $e){return $e->getMessage();}throw new RuntimeException('No redirect');};
foreach(['open','complete','skipped'] as $status){
 $url=$save(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>$status,'offer_line_price'=>[$line=>'42,35'],'offer_row_from'=>[701=>'1']]);
 orderingAssertSame('/system/offers/block-edit/?offer_id=10&id=119&saved=1',$url,'Native previous destination');
 orderingAssertSame($status,$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Native status roundtrip');
 orderingAssertSame(42.35,(float)$p->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.$line)->fetchColumn(),'Native price roundtrip');
}
$save([]);orderingAssertSame('skipped',$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Native old form');
$url=$save(['matrix_submit_action'=>'finish_offer_matrix_and_next','edit_status'=>'open']);
orderingAssertSame('complete',$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Native finish');check(str_contains($url,'previous_completed=1'),'Native finish redirect');
$reject=function(array $post)use($save,$p){$status=$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn();$prices=$p->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();try{$save($post);throw new LogicException('Expected rejection');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}orderingAssertSame($status,$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Native status rollback');orderingAssertSame($prices,$p->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Native price rollback');check(!$p->inTransaction(),'Native dangling transaction');};
$p->exec("UPDATE users SET status='blocked'");$reject(['edit_status'=>'open']);$p->exec("UPDATE users SET status='active'");
$p->exec('DELETE FROM user_roles');$reject(['edit_status'=>'open']);$p->exec('INSERT INTO user_roles VALUES(77,2)');$save(['edit_status'=>'skipped']);
$p->exec("CREATE TRIGGER dock_fail_price BEFORE UPDATE ON offer_freight_tariff_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic write failure'");
$reject(['edit_status'=>'complete','offer_line_price'=>[$line=>'999']]);$p->exec('DROP TRIGGER dock_fail_price');
orderingAssertSame($foreign,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id<>120 OR block_instance_id IS NULL ORDER BY id')->fetchAll(),'Native offer/block scope');
check((int)$p->query('SELECT COUNT(*) FROM offer_freight_matrix_cells')->fetchColumn()>0,'Native snapshots missing');
echo "PASS native MariaDB freight dock: price/status/snapshot save, finish redirect, old forms, live roles, rollback and scope.\n";
    } finally {$pdo->exec('DROP DATABASE `'.$database.'`');}
}
