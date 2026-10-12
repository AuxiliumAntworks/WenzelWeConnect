<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\FtlPriceListWriteService as Write;
use App\Services\FtlPriceListService as Ftl;
use App\Core\Database;
use App\Database\MigrationRunner;
function ok(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function deny(callable $call):void{try{$call();}catch(DomainException){return;}throw new RuntimeException('Unauthorized/invalid write succeeded');}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
ok(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
ok(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Not an isolated server');
$db='weconnect_ftl_prices_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$_ENV['TENANT_OFFER_READS']='0';$_ENV['APP_ENV']='local';$_SESSION=[];
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
 // Use the repository's actual ENUM contract, not a permissive VARCHAR substitute.
 $schema=file_get_contents(dirname(__DIR__).'/_database/migrations/016_repair_block_loading.sql');
 ok(preg_match('/MODIFY block_type (ENUM\([^;]+)\s*;/i', $schema, $match)===1,'Production block_type definition missing');
 $blockTypeDefinition=trim($match[1]);

 foreach([
 'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
 'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
 'CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
 'CREATE TABLE offers(id INT PRIMARY KEY,status VARCHAR(40),hidden_at DATETIME NULL)',
 'CREATE TABLE offer_block_instances(id INT PRIMARY KEY,block_id INT,offer_id INT,block_code VARCHAR(100),title VARCHAR(190),content LONGTEXT,data_json LONGTEXT,edit_status VARCHAR(40),is_enabled INT,updated_at DATETIME)',
 'CREATE TABLE offer_block_categories(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(100) UNIQUE,name VARCHAR(100),description TEXT,sort_order INT,is_active INT,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE offer_blocks(id INT AUTO_INCREMENT PRIMARY KEY,category_id INT,group_code VARCHAR(100),sector_code VARCHAR(100),structure_area_key VARCHAR(100),code VARCHAR(100) UNIQUE,name VARCHAR(100),description TEXT,block_type VARCHAR(40),default_title VARCHAR(100),default_display_number VARCHAR(40),default_content TEXT,default_data_json LONGTEXT,default_text_align VARCHAR(40),config_json TEXT,is_required INT,is_repeatable INT,sort_order INT,is_active INT,service_group_kinds TEXT,service_group_terms INT,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE offer_block_sector_map(block_id INT,sector_code VARCHAR(100),sort_order INT,created_at DATETIME,updated_at DATETIME,PRIMARY KEY(block_id,sector_code))'
 ] as $sql)$pdo->exec(str_replace('block_type VARCHAR(40)', 'block_type '.$blockTypeDefinition, $sql).' ENGINE=InnoDB');
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/400_offer_ftl_price_list.sql');
 $repair=file_get_contents(dirname(__DIR__).'/_database/migrations/401_repair_ftl_price_list_block_type.sql');
 $run=function(string $source)use($pdo):void{
  foreach(MigrationRunner::splitStatements($source) as $sql){
   $pdo->exec($sql);
   foreach($pdo->query('SHOW WARNINGS')->fetchAll() as $warning)ok((int)$warning['Code']===1062,'Unexpected migration warning: '.json_encode($warning));
  }
 };
 $run($repair); // Harmless if no catalog entry exists yet.
 foreach([1,2] as $_)$run($migration);
 ok($pdo->query('SELECT block_type FROM offer_blocks')->fetchColumn()==='freight_table','Fresh migration wrote an invalid ENUM value');
 // Reproduce #1265 from the original migration on the real ENUM under strict mode.
 $pdo->exec("UPDATE IGNORE offer_blocks SET block_type='freight' WHERE code='freight.ftl_price_list'");
 $warnings=$pdo->query('SHOW WARNINGS')->fetchAll();
 ok(in_array(1265,array_map(fn($w)=>(int)$w['Code'],$warnings),true),'Original truncation was not reproduced');
 ok($pdo->query('SELECT block_type FROM offer_blocks')->fetchColumn()==='','Original coercion state missing');
 $before=$pdo->query('SELECT * FROM offer_blocks')->fetch();
 $run($repair);$run($repair);
 $after=$pdo->query('SELECT * FROM offer_blocks')->fetch();
 ok($after['block_type']==='freight_table','Existing malformed entry not repaired');
 unset($before['block_type'],$before['updated_at'],$after['block_type'],$after['updated_at']);
 ok($before===$after,'Repair changed catalog content or configuration');

 ok((int)$pdo->query('SELECT COUNT(*) FROM offer_blocks')->fetchColumn()===1,'Migration not idempotent');
 $catalog=$pdo->query('SELECT * FROM offer_blocks')->fetch();
 ok(App\Services\OfferBlockEditorRegistry::kind($catalog)==='ftl_price_list','Catalog editor wrong');
 App\Services\OfferServiceGroupPolicy::assertAssignment($catalog,'ftl');App\Services\OfferServiceGroupPolicy::assertAssignment($catalog,'ltl_ftl');
 deny(fn()=>App\Services\OfferServiceGroupPolicy::assertAssignment($catalog,'warehouse'));
 $pdo->exec("UPDATE offer_blocks SET name='Individuelle FTL-Bezeichnung'");
 $run($migration);$run($repair);
 ok($pdo->query('SELECT name FROM offer_blocks')->fetchColumn()==='Individuelle FTL-Bezeichnung','Repeat migration overwrote customization');
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'inactive'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(4,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1); INSERT INTO offers VALUES(10,'draft',NULL),(11,'approved',NULL)");
 $pdo->exec("INSERT INTO offer_block_instances VALUES(20,1,10,'freight.ftl_price_list','FTL-Preisliste','','{}','open',1,'2026-10-08 12:00:00')");
 $row=fn()=>$pdo->query('SELECT * FROM offer_block_instances WHERE id=20')->fetch();
 $source=file_get_contents(__DIR__.'/support/ftl_price_list.txt');
 $data=Ftl::fromPost(['ftl_price_list_present'=>'1','ftl_loading_place'=>'Test-Lager','ftl_price_source'=>$source],[],['RS'=>'Serbien','SI'=>'Slowenien','DE'=>'Deutschland','HU'=>'Ungarn']);
 $json=json_encode(['editor'=>'ftl_price_list','ftl_price_list'=>$data],JSON_THROW_ON_ERROR);
 $save=function(int $actor,string $revision,int $offer=10)use($pdo,$json){Write::execute($pdo,$actor,$offer,20,$revision,['data_json=:data_json'],[':data_json'=>$json,':id'=>20,':offer_id'=>$offer]);};
 $revision=Write::revision($row());$save(1,$revision);ok($row()['data_json']===$json,'Sysadmin with no memberships/grants did not save');
 deny(fn()=>$save(1,$revision)); // stale form
 $save(2,Write::revision($row())); // ordinary editor
 foreach([3,4] as $actor)deny(fn()=>$save($actor,Write::revision($row())));
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');deny(fn()=>$save(1,Write::revision($row())));
 $pdo->exec("UPDATE users SET status='inactive' WHERE id=2");deny(fn()=>$save(2,Write::revision($row())));
 $pdo->exec("UPDATE users SET status='active' WHERE id=2");deny(fn()=>$save(2,Write::revision($row()),11));
 $pdo->exec("UPDATE offers SET status='approved' WHERE id=10");deny(fn()=>$save(2,Write::revision($row())));
 $pdo->exec("UPDATE offers SET status='draft' WHERE id=10");
 $_ENV['TENANT_OFFER_READS']='1';deny(fn()=>$save(2,Write::revision($row())));$_ENV['TENANT_OFFER_READS']='0';
 ok($row()['data_json']===$json&&!$pdo->inTransaction(),'Denied write changed data or leaked transaction');
 $loaded=App\Services\OfferBlockDataService::instanceData($row());ok($loaded['ftl_price_list']===$data,'Real DB round trip differs');
 $beforeInstances=$pdo->query('SELECT * FROM offer_block_instances')->fetchAll();
 $run($repair);
 ok($beforeInstances===$pdo->query('SELECT * FROM offer_block_instances')->fetchAll(),'Repair changed offer instances');
 echo "PASS: actual production ENUM, reproduced #1265, warning-free fresh migration and repeatable repair preserving content; additive/repeatable catalog migration; normal editor and global Sysadmin; blocked account, revoked role, stale form, wrong offer, locked offer and tenant-mode boundary; real DB round trip.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
