<?php
declare(strict_types=1);
namespace App\Services { function redirect(string $url): never { throw new \ConversionRedirect($url); } }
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

// Historic WP rows stay unchanged regardless of conversion mode and ab-price option.
foreach ([[701,1,'1 EUP',10],[702,2,'2 EUP',20],[703,11,'ab 11 EUP',30],[704,0,'WP',40],[705,17,'AB 17 EUP',50]] as [$id,$count,$label,$sort]) {
 freightPdfInsert('freight_tariff_price_rows',['id'=>$id,'tariff_set_id'=>50,'pallet_count'=>$count,'row_label'=>$label,'sort_order'=>$sort]);
 foreach ([801,802] as $zone) { freightPdfInsert('freight_tariff_prices',['id'=>$id*10+$zone,'tariff_set_id'=>50,'price_row_id'=>$id,'zone_id'=>$zone,'net_price'=>$id===702?($zone===801?0:-5.25):120,'currency'=>'EUR']); }
}
foreach ([[10,120],[10,220],[11,320],[10,0]] as [$offer,$block]) { Matrix::materialize($p,$offer,50,$block,77); }
$p->exec("UPDATE offer_freight_tariff_lines SET quantity=3,net_total=ROUND(net_price*3,2) WHERE block_instance_id=120");
$initial=$p->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
$master=$p->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll();
$foreign=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll();
foreach (['divide','multiply'] as $mode) {
 foreach ([null,'0','1',['1']] as $flag) {
  foreach ($initial as $line) {
   $q=$p->prepare('UPDATE offer_freight_tariff_lines SET net_price=?,net_total=?,note=?,updated_by=?,updated_at=? WHERE id=?');
   $q->execute([$line['net_price'],$line['net_total'],$line['note'],$line['updated_by'],$line['updated_at'],$line['id']]);
  }
  $_POST=['action'=>'convert_offer_matrix_prices','tariff_set_id'=>50,'matrix_price_conversion_mode'=>$mode];
  if($flag!==null) { $_POST['matrix_price_conversion_skip_from']=$flag; }
  try { (new Save())->handle($p,10,120,0); } catch(ConversionRedirect $e) { contactRoleAssert(str_contains($e->getMessage(),'matrix_prices_converted='.$mode),'Redirect changed'); }
  $fresh=$p->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
  foreach ($fresh as $i=>$line) {
   $old=$initial[$i];
   if ((int)$line['block_instance_id']!==120) { orderingAssertSame($old,$line,'Unrelated offer/block changed');continue; }
   $skip=(int)$line['price_row_id']===704 || ($flag==='1' && in_array((int)$line['price_row_id'],[703,705],true));
   if($skip) { orderingAssertSame($old,$line,'Excluded price/total/note/actor/timestamp changed');continue; }
   $factor=[701=>1,702=>2,703=>11,705=>17][(int)$line['price_row_id']];
   $expected=round($mode==='multiply' ? (float)$old['net_price']*$factor : (float)$old['net_price']/$factor,2);
   orderingAssertSame($expected,(float)$line['net_price'],'Conversion factor incorrect');
   orderingAssertSame(round(3*$expected,2),(float)$line['net_total'],'Quantity total incorrect');
  }
  // Read back through the actual offer/PDF path and compare the persisted snapshot.
  $rows=Pdf::customerMatrixRows($p,10,120,50);
  orderingAssertSame(10,count($rows),'Read-back lost a matrix cell');
  $snapshot=$p->query('SELECT c.source_offer_line_id,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id WHERE m.offer_id=10 AND m.block_instance_id=120')->fetchAll();
  $byId=array_column($fresh,'net_price','id');
  orderingAssertSame(10,count($snapshot),'Snapshot missing');
  foreach($snapshot as $cell) { orderingAssertSame((float)$byId[$cell['source_offer_line_id']],(float)$cell['price'],'Snapshot differs from persisted prices'); }
 }
}
orderingAssertSame($master,$p->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll(),'Master tariff changed');
orderingAssertSame($foreign,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll(),'Foreign scope changed');
// Existing WP survives renumbering and older open forms without reinterpretation.
$legacyBefore=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=704 ORDER BY id')->fetchAll();
$masterLegacyBefore=$p->query('SELECT * FROM freight_tariff_price_rows WHERE id=704')->fetch();
App\Services\OfferFreightRowLabelService::save($p,10,120,50,[704=>'1'],77);
$_POST=['action'=>'renumber_offer_matrix_rows','tariff_set_id'=>50,'matrix_renumber_start'=>1];
try { (new Save())->handle($p,10,120,0); } catch(ConversionRedirect $e) {}
orderingAssertSame($legacyBefore,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=704 ORDER BY id')->fetchAll(),'Historical WP mutated by renumber or ab flag');
orderingAssertSame($masterLegacyBefore,$p->query('SELECT * FROM freight_tariff_price_rows WHERE id=704')->fetch(),'Historical WP master row mutated');
$beforeNew=$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll();
$_POST=['action'=>'add_offer_matrix_row','tariff_set_id'=>50,'new_row_label'=>'WP'];
try { (new Save())->handle($p,10,120,0); throw new LogicException('New WP row accepted'); }
catch(ConversionRedirect $e) { contactRoleAssert(str_contains($e->getMessage(),'wp_retired=1'),'Wrong WP add-row error'); }
orderingAssertSame($beforeNew,$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll(),'Rejected WP creation wrote data');
// Import validation happens before replacing any stored matrix rows/prices.
$beforeImport=[];
foreach (['freight_tariff_price_rows','freight_tariff_prices','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table) {
 $beforeImport[$table]=$p->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();
}
try { (new App\Services\FreightMatrixImportService())->import($p,50,"Zonen\tAT\t1\n1\tFP\t50\nWP\tFP\t10",true);throw new LogicException('WP import accepted'); }
catch(RuntimeException $e) { contactRoleAssert(str_contains($e->getMessage(),'WP wird nicht mehr'),'Wrong WP import error'); }
foreach ($beforeImport as $table=>$before) { orderingAssertSame($before,$p->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll(),'Rejected WP import modified '.$table); }
$source=file_get_contents(__DIR__.'/../app/Views/offers/freight.php');
contactRoleAssert(str_contains($source,'name="matrix_price_conversion_skip_from" value="1"'),'Conversion checkbox missing');
echo "offer freight conversion skip-from test passed (native MariaDB)\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
}
