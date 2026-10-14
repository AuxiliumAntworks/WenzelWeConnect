<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Database/MigrationRunner.php';
require dirname(__DIR__).'/app/Services/ContactAreaSeedService.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-loadlabels';
if(is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Isolated database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch(PDO::FETCH_ASSOC);
if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Unsafe server');
$db='test_load_labels_'.getmypid();$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$tables=['offer_service_categories','offer_block_categories','offer_blocks','offer_block_groups','offer_block_sectors','wenzel_contact_areas','wenzel_contact_departments','offer_settings'];
$sqls=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/416_full_load_labels.sql'));
$run=static function()use($pdo,$sqls):void{try{foreach($sqls as $sql)$pdo->exec($sql);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}};
try{
 foreach($tables as $table){
  $pdo->exec("CREATE TABLE $table (id INT PRIMARY KEY, code VARCHAR(100), name VARCHAR(180), label VARCHAR(180), description TEXT, default_title VARCHAR(220), setting_value TEXT, is_active INT) ENGINE=InnoDB");
  $insert=$pdo->prepare("INSERT INTO $table VALUES (?,?,?,?,?,?,?,?)");
  foreach(['LTL','FTL','LTL/FTL INT. STMK','LTL / FTL','FTL / Komplettladung','LTL / Teilladung','FTL-Komplettladung','FTL-Ladung','CUSTOM_FTL LTLVALUE ltl ftl'] as $i=>$name)$insert->execute([$i+1,'ltl_ftl',$name,$name,$name,$name,'{"ltl":"LTL","ftl":"FTL"}',1]);
 }
 $pdo->exec('CREATE TABLE offer_block_instances(id INT PRIMARY KEY,title TEXT,content TEXT,data_json TEXT) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO offer_block_instances VALUES(1,'Historisch LTL/FTL','FTL vertraglich','{\"ftl\":\"FTL\"}')");
 $snapshot=static function()use($pdo,$tables):array{$out=[];foreach([...$tables,'offer_block_instances'] as $table)$out[$table]=$pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);return $out;};
 $before=$snapshot();$mode=$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();$run();$after=$snapshot();
 $map=['LTL'=>'Teilladung','FTL'=>'Komplettladung','LTL/FTL INT. STMK'=>'Teil- und Komplettladung INT. STMK','LTL / FTL'=>'Teil- und Komplettladung','FTL / Komplettladung'=>'Komplettladung','LTL / Teilladung'=>'Teilladung','FTL-Komplettladung'=>'Komplettladung','FTL-Ladung'=>'Komplettladung','CUSTOM_FTL LTLVALUE ltl ftl'=>'CUSTOM_FTL LTLVALUE ltl ftl'];
 foreach($tables as $table){
  $cols=match($table){'offer_service_categories','offer_block_categories'=>['name','description'],'offer_blocks'=>['name','description','default_title'],'offer_settings'=>['label','description'],default=>['name']};
  $expected=$before[$table];foreach($expected as &$row)foreach($cols as $c)$row[$c]=$map[$row[$c]];unset($row);
  $assert($after[$table]===$expected,'Unexpected change: '.$table);
 }
 $assert($after['offer_block_instances']===$before['offer_block_instances'],'Historical instances changed');
 $assert($mode===$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(),'SQL mode not restored');
 $run();$assert($snapshot()===$after,'Migration not idempotent');
 // A collision must roll back every preceding catalog update, including when server SQL mode is lax.
 $pdo->exec("UPDATE offer_service_categories SET name='LTL' WHERE id=1");
 $pdo->exec("DELETE FROM wenzel_contact_areas WHERE id<>1");
 $pdo->exec("UPDATE wenzel_contact_areas SET name='LTL' WHERE id=1");
 $pdo->exec("INSERT INTO wenzel_contact_areas(id,name) VALUES(99,'Teilladung')");
 $pdo->exec('ALTER TABLE wenzel_contact_areas ADD UNIQUE KEY unique_name(name)');
 $pdo->exec("SET SESSION sql_mode=''");$prior=$snapshot();$failed=false;try{$run();}catch(PDOException){$failed=true;}
 $assert($failed&&$snapshot()===$prior,'Collision left partial updates');
 $pdo->exec('DELETE FROM wenzel_contact_areas WHERE id=99');
 $pdo->exec("UPDATE offer_block_sectors SET name=CONCAT(REPEAT('X',78),' LTL') WHERE id=1");
 $pdo->exec('ALTER TABLE offer_block_sectors MODIFY name VARCHAR(82)');
 $prior=$snapshot();$failed=false;try{$run();}catch(PDOException){$failed=true;}
 $assert($failed&&$snapshot()===$prior,'Long name truncated or partial update');
 // Both names identify the same existing area during rolling file deployment.
 $pdo->exec('DROP TABLE wenzel_contact_areas');
 $pdo->exec('CREATE TABLE wenzel_contact_areas(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) UNIQUE,sort_order INT,is_active INT,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO wenzel_contact_areas(name,sort_order,is_active) VALUES ('LTL/FTL national',20,0),('LTL/FTL international',30,1)");
 $oldIds=$pdo->query('SELECT id,name,is_active FROM wenzel_contact_areas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
 App\Services\ContactAreaSeedService::ensureDefaults($pdo);App\Services\ContactAreaSeedService::ensureDefaults($pdo);
 $assert((int)$pdo->query('SELECT COUNT(*) FROM wenzel_contact_areas')->fetchColumn()===8,'Legacy seeds duplicated');
 $assert($pdo->query('SELECT id,name,is_active FROM wenzel_contact_areas WHERE id IN(1,2) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$oldIds,'Seed changed existing identities/activity');
 $pdo->exec("UPDATE wenzel_contact_areas SET name=REPLACE(name,'LTL/FTL','Teil- und Komplettladung')");
 App\Services\ContactAreaSeedService::ensureDefaults($pdo);
 $assert((int)$pdo->query('SELECT COUNT(*) FROM wenzel_contact_areas')->fetchColumn()===8,'New seeds duplicated');
 $pdo->exec('DELETE FROM wenzel_contact_areas');App\Services\ContactAreaSeedService::ensureDefaults($pdo);
 $assert((int)$pdo->query("SELECT COUNT(*) FROM wenzel_contact_areas WHERE name LIKE 'Teil- und Komplettladung%'")->fetchColumn()===2,'Fresh seed lacks full labels');
 echo "PASS: load labels migration, exact boundaries, combined labels, identifiers/history, idempotency, SQL mode, collision/length rollback.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
