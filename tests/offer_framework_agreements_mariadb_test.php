<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void { if(str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
function verify(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
verify(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
verify(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_framework_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
 $pdo->exec('USE `'.$db.'`');
 // Real original catalog DDL; subsequent additive columns needed by this seed.
 $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/007_offer_document_blocks.sql');
 foreach(App\Database\MigrationRunner::splitStatements($sql) as $stmt) {
  if (preg_match('/CREATE TABLE IF NOT EXISTS (offer_block_categories|offer_blocks) \(/',$stmt) || str_contains($stmt,'INSERT IGNORE INTO offer_block_categories ')) $pdo->exec($stmt);
 }
 $pdo->exec("ALTER TABLE offer_blocks MODIFY block_type VARCHAR(40), ADD group_code VARCHAR(80), ADD sector_code VARCHAR(40), ADD structure_area_key VARCHAR(80), ADD default_display_number VARCHAR(40), ADD default_data_json JSON, ADD default_text_align VARCHAR(20), ADD service_group_kinds TEXT NULL, ADD service_group_terms TINYINT NULL");
 $map=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/036_offer_block_sector_multiselect.sql'))[0];$pdo->exec($map);
 $pdo->exec("INSERT INTO offer_blocks(category_id,code,name,created_at,updated_at) SELECT id,'existing','Unverändert',NOW(),NOW() FROM offer_block_categories WHERE code='terms'");
 $before=$pdo->query("SELECT * FROM offer_blocks WHERE code='existing'")->fetch();
 $statements=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/409_offer_framework_agreements.sql'));
 $run=static function()use($pdo,$statements):void{foreach($statements as $statement)$pdo->exec($statement);};
 $run();$first=$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();$run();
 verify($first===$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll(),'Repeat changed catalog');
 verify($before===$pdo->query("SELECT * FROM offer_blocks WHERE code='existing'")->fetch(),'Existing catalog changed');
 $block=$pdo->query("SELECT * FROM offer_blocks WHERE code='custom.text.rahmenvereinbarungen'")->fetch();
 verify($block['name']==='Rahmenvereinbarungen'&&$block['default_content']===''&&!(int)$block['is_required']&&(int)$block['is_repeatable']===1&&(int)$block['is_active']===1,'Defaults');
 verify(App\Services\OfferBlockEditorRegistry::kind($block)==='free_text','Wrong editor');
 verify($block['sector_code']==='general'&&App\Services\OfferServiceGroupPolicy::kinds($block)===[]&&!App\Services\OfferServiceGroupPolicy::isBasis($block),'Not universally usable');
 foreach(array_keys(App\Services\OfferServiceGroupPolicy::KINDS) as $kind)App\Services\OfferServiceGroupPolicy::assertAssignment($block,$kind);
 verify($pdo->query('SELECT sector_code FROM offer_block_sector_map')->fetchAll(PDO::FETCH_COLUMN)===['general'],'Sector map');
 // A later manual change, including deactivation and sector selection, must survive replay.
 $pdo->exec("UPDATE offer_blocks SET name='Individuell', default_content='Erhalten', is_active=0 WHERE code='custom.text.rahmenvereinbarungen'");
 $pdo->exec("UPDATE offer_block_sector_map SET sector_code='road'");$run();
 verify($pdo->query("SELECT default_content FROM offer_blocks WHERE code='custom.text.rahmenvereinbarungen'")->fetchColumn()==='Erhalten','Customized content overwritten');
 verify((int)$pdo->query("SELECT is_active FROM offer_blocks WHERE code='custom.text.rahmenvereinbarungen'")->fetchColumn()===0,'Reactivated');
 verify($pdo->query('SELECT sector_code FROM offer_block_sector_map')->fetchColumn()==='road','Customized sector overwritten');
 echo "PASS framework migration: insertion, replay, all service kinds, customizations and existing catalog preserved\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
