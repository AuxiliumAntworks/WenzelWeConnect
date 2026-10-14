<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferCreationTemplateCatalog as Catalog;
use App\Database\MigrationRunner;
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $call):void{try{$call();}catch(DomainException|LogicException){return;}throw new RuntimeException('Expected rejection');}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic DB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();check(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Synthetic server required');
$db='weconnect_pdf_catalog_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE offers(id INT PRIMARY KEY,title VARCHAR(100),template_id INT,creation_template_id INT); INSERT INTO offers VALUES(7,'Historical',1,NULL);
 CREATE TABLE offer_templates(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(180),description TEXT,template_type VARCHAR(20),intro_text TEXT,footer_text TEXT,terms_text TEXT,is_default INT,is_active INT,created_at DATETIME,updated_at DATETIME);
 INSERT INTO offer_templates VALUES(1,'Standardangebot','Saved','standard','Original intro','Original footer','Original terms',1,1,NOW(),NOW());
 CREATE TABLE offer_block_template_sets(id INT PRIMARY KEY,code VARCHAR(100),creation_kind VARCHAR(20),service_groups_json TEXT,is_active INT);
 INSERT INTO offer_block_template_sets VALUES(10,'offer_creation_annual','annual',NULL,1),(11,'offer_creation_daily','daily','[]',1);
 CREATE TABLE offer_block_template_items(id INT PRIMARY KEY,template_id INT);
 CREATE TABLE app_tenants(id INT PRIMARY KEY); INSERT INTO app_tenants VALUES(1),(2),(3);
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
 CREATE TABLE tenant_offer_resource_grants(resource_kind VARCHAR(40),resource_id INT,tenant_id INT,created_by INT NOT NULL,created_at DATETIME,PRIMARY KEY(resource_kind,resource_id,tenant_id));
 INSERT INTO tenant_offer_resources VALUES('template',1,1); INSERT INTO tenant_offer_resource_grants VALUES('template',1,2,45,NOW());");
 $_ENV['OFFER_CREATION_TEMPLATES']='1';$_ENV['OFFER_SERVICE_GROUPS']='0';check(!Catalog::enabled($pdo),'Old flag must not activate wrong choice');
 $offerBefore=$pdo->query('SELECT * FROM offers')->fetch();$old=$pdo->query('SELECT * FROM offer_templates WHERE id=1')->fetch();
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/414_offer_pdf_templates.sql');
 // Simulate interruption after template INSERTs but before resource grants commit.
 foreach(MigrationRunner::splitStatements($migration) as $sql){if(str_contains($sql,'EXECUTE pdf_template_resources'))break;$pdo->exec($sql);}
 check($pdo->inTransaction(),'Template/resource initialization must be atomic');$pdo->rollBack();
 check(!Catalog::enabled($pdo),'Partial schema without profiles must not activate');
 check((int)$pdo->query('SELECT COUNT(*) FROM offer_templates')->fetchColumn()===1,'Partial migration leaked profiles');
 foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 check(Catalog::enabled($pdo),'Correction should be ready without service-group flag');
 $choices=Catalog::choices($pdo,1);check(array_column($choices,'label')===['Jahresofferte','Tagespreisofferte'],'PDF labels/order');
 $annual=(int)$choices[0]['id'];$daily=(int)$choices[1]['id'];check(count(Catalog::choices($pdo,2))===2&&Catalog::choices($pdo,3)===[],'Document template resource boundary');
 $new=$pdo->query('SELECT * FROM offer_templates WHERE id='.$annual)->fetch();foreach(['intro_text','footer_text','terms_text','template_type'] as $key)check($new[$key]===$old[$key],'Existing layout/text baseline changed');
 $oldAfter=$pdo->query('SELECT * FROM offer_templates WHERE id=1')->fetch();unset($oldAfter['pdf_layout_key']);check($oldAfter===$old,'Standard template changed');
 check($pdo->query('SELECT * FROM offers')->fetch()===$offerBefore,'Offer reclassified by migration');
 check((int)$pdo->query('SELECT is_active FROM offer_block_template_sets WHERE id=10')->fetchColumn()===0,'Untouched accidental preset remains active');
 check((int)$pdo->query('SELECT is_active FROM offer_block_template_sets WHERE id=11')->fetchColumn()===1,'Configured preset overwritten');
 $pdo->exec('DELETE FROM tenant_offer_resource_grants WHERE resource_id='.$annual);
 foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 check((int)$pdo->query('SELECT COUNT(*) FROM offer_templates')->fetchColumn()===3,'Repeated migration duplicates templates');
 check(count(Catalog::choices($pdo,2))===1,'Repeated migration recreates revoked grant');
 reject(fn()=>Catalog::selection($pdo,$annual,null));$pdo->beginTransaction();Catalog::selection($pdo,$daily,2);reject(fn()=>Catalog::selection($pdo,$annual,3));reject(fn()=>Catalog::selection($pdo,1,null));$pdo->rollBack();
 $pdo->exec('UPDATE offer_templates SET is_active=0 WHERE id='.$daily);$pdo->beginTransaction();reject(fn()=>Catalog::selection($pdo,$daily,null));$pdo->rollBack();
 echo "PASS: correction migration repeatable; real PDF templates cloned from old baseline; no offer changes; no block restrictions/presets; untouched cleanup; explicit ownership/grants; no grant resurrection; inactive/foreign rejection.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
