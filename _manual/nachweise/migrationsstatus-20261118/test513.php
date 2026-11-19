<?php
declare(strict_types=1);
function gv(array $m, string $c){ if(preg_match('~^enum\\(\'([^\']*)\'~',$m['ct'],$x)) return $x[1]; if(in_array($m['t'],['datetime','timestamp'],true)) return '2026-01-01 00:00:00'; if($m['t']==='date') return '2026-01-01'; if(str_contains($m['t'],'int')||in_array($m['t'],['decimal','float','double'],true)) return 0; if(in_array($m['t'],['json','longtext'],true)) return '{}'; return 'x'; }
$root='/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect';
require $root.'/app/Database/MigrationRunner.php';
use App\Database\MigrationRunner;
$pdo=new PDO('mysql:unix_socket=/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock;charset=utf8mb4',get_current_user(),'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,Pdo\Mysql::ATTR_USE_BUFFERED_QUERY=>true,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db='mig513_'.bin2hex(random_bytes(4)); foreach($pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'mig513\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $old) $pdo->exec("DROP DATABASE `$old`");
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo->exec("USE `$db`");
$run=function(string $f) use($pdo){ $err=0; foreach(MigrationRunner::splitStatements(file_get_contents($f)) as $st){ try{$q=$pdo->query($st); if($q){do{try{$q->fetchAll();}catch(Throwable){}}while($q->nextRowset()); $q->closeCursor();}}catch(Throwable $e){$err++; if(str_contains($f,'513_')) throw $e;} } return $err; };
$files=glob($root.'/_database/migrations/*.sql'); sort($files);
foreach($files as $f){ if(str_contains($f,'/513_')) continue; $run($f); }
$x=fn($s)=>$pdo->exec($s);
$try=function($s) use($pdo){ try{$pdo->exec($s);}catch(Throwable $e){ echo "  (vorbereiten) ".$e->getMessage()."\n"; } };
// Produktivzustand nachstellen
$try('ALTER TABLE wenzel_contacts DROP INDEX idx_wenzel_contacts_area, DROP INDEX idx_wenzel_contacts_role, DROP INDEX idx_wenzel_contacts_deleted_at, DROP COLUMN signature_height_px');
$try('ALTER TABLE offer_intermodal_geocode_cache DROP INDEX idx_intermodal_geocode_updated');
$try('ALTER TABLE leads DROP INDEX idx_leads_deleted_at');
$try('ALTER TABLE tender_notes DROP INDEX idx_tender_notes_updater');
$try('ALTER TABLE improvement_suggestion_replies DROP FOREIGN KEY fk_improvement_suggestion_replies_suggestion');
$try('ALTER TABLE improvement_suggestion_replies DROP FOREIGN KEY fk_improvement_suggestion_replies_sender');
$try('ALTER TABLE improvement_suggestion_replies DROP INDEX fk_improvement_suggestion_replies_sender');
$try('ALTER TABLE newsletter_deliveries DROP FOREIGN KEY fk_newsletter_delivery_recipient');
$try('ALTER TABLE newsletter_deliveries ADD CONSTRAINT fk_newsletter_delivery_recipient FOREIGN KEY (recipient_id) REFERENCES newsletter_recipients(id) ON DELETE CASCADE');
$try('ALTER TABLE newsletter_campaigns DROP FOREIGN KEY fk_newsletter_campaign_list');
$try('ALTER TABLE newsletter_campaigns ADD CONSTRAINT fk_newsletter_campaign_list FOREIGN KEY (list_id) REFERENCES newsletter_recipient_lists(id) ON DELETE RESTRICT');
// synthetische Daten
$x("UPDATE offer_settings SET description='Jahr als Bestandteil der Angebotsnummer verwenden', updated_at='2026-05-21 16:01:53' WHERE setting_key='offer_number_year'");
$x("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) SELECT 'offer_number_year','1','boolean','x','Jahr als Bestandteil der Angebotsnummer verwenden',1,NOW(),'2026-05-21 16:01:53' FROM DUAL WHERE NOT EXISTS(SELECT 1 FROM offer_settings WHERE setting_key='offer_number_year')");
$cols=array_column($pdo->query("SELECT COLUMN_NAME c, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, DATA_TYPE t, COLUMN_TYPE ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$db' AND TABLE_NAME='customers'")->fetchAll(),null,'c');
$need=[];foreach($cols as $c=>$m){ if($m['n']==='NO'&&$m['d']===null&&!str_contains($m['e'],'auto_increment')) $need[$c]=gv($m,$c); }
$need['country_code']='A'; $need['name']=$need['name']??'Test A'; if(isset($cols['company_name'])) $need['company_name']='Test GmbH';
$pdo->prepare('INSERT INTO customers('.implode(',',array_keys($need)).') VALUES('.implode(',',array_fill(0,count($need),'?')).')')->execute(array_values($need));
$x("INSERT INTO customers (".implode(',',array_keys($need)).") SELECT ".implode(',',array_map(fn($k)=>$k==='country_code'?"'DE'":(is_string($need[$k])&&!preg_match('~^\\d{4}-~',$need[$k])&&$need[$k]!=='{}'?$pdo->quote($need[$k].'2'):$pdo->quote((string)$need[$k])),array_keys($need))));
$blk=$pdo->query("SELECT id FROM offer_blocks WHERE code='route.destinations'")->fetchColumn();
echo "Block route.destinations: ".var_export($blk,true)."\n";
$icols=array_column($pdo->query("SELECT COLUMN_NAME c, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, DATA_TYPE t, COLUMN_TYPE ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$db' AND TABLE_NAME='offer_block_instances'")->fetchAll(),null,'c');
$mk=function(string $json) use($pdo,$icols,$blk){ $v=[]; foreach($icols as $c=>$m){ if($m['n']==='NO'&&$m['d']===null&&!str_contains($m['e'],'auto_increment')) $v[$c]=gv($m,$c); } $v['block_id']=$blk; $v['data_json']=$json; $v['updated_at']='2026-05-23 11:51:00';
  $pdo->prepare('INSERT INTO offer_block_instances('.implode(',',array_keys($v)).') VALUES('.implode(',',array_fill(0,count($v),'?')).')')->execute(array_values($v)); return (int)$pdo->lastInsertId(); };
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
$i1=$mk('{"destinations":{"pickup":{"street":"A","has_ramp":true,"has_forklift":false},"delivery":{"street":"B","needs_tail_lift":true}},"other":1}');
$i2=$mk('{"destinations":{"pickup":{"street":"C"},"delivery":{"street":"D"}}}');
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$snap=fn()=>[
 'idx'=>$pdo->query("SELECT CONCAT(TABLE_NAME,'.',INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='$db' AND INDEX_NAME IN ('idx_wenzel_contacts_area','idx_wenzel_contacts_role','idx_wenzel_contacts_deleted_at','idx_intermodal_geocode_updated','idx_leads_deleted_at','idx_tender_notes_updater') GROUP BY 1 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
 'col'=>$pdo->query("SELECT CONCAT(COLUMN_TYPE,'|',IS_NULLABLE,'|',COLUMN_DEFAULT) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$db' AND TABLE_NAME='wenzel_contacts' AND COLUMN_NAME='signature_height_px'")->fetchColumn(),
 'fk'=>$pdo->query("SELECT CONCAT(CONSTRAINT_NAME,':',DELETE_RULE) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='$db' AND CONSTRAINT_NAME IN ('fk_improvement_suggestion_replies_suggestion','fk_improvement_suggestion_replies_sender','fk_newsletter_delivery_recipient','fk_newsletter_campaign_list') ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
 'desc046'=>$pdo->query("SELECT description FROM offer_settings WHERE setting_key='offer_number_year'")->fetchColumn(),
 'cc'=>$pdo->query("SELECT GROUP_CONCAT(country_code ORDER BY id) FROM customers")->fetchColumn(),
 'i1'=>$pdo->query("SELECT CONCAT(data_json,' @',updated_at) FROM offer_block_instances WHERE id=$i1")->fetchColumn(),
 'i2'=>$pdo->query("SELECT CONCAT(data_json,' @',updated_at) FROM offer_block_instances WHERE id=$i2")->fetchColumn(),
];
echo "VORHER: ".json_encode($snap(),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
$t=hrtime(true); $run($root.'/_database/migrations/513_backfill_missing_migration_effects.sql'); echo "Lauf 1 ok (".round((hrtime(true)-$t)/1e6)." ms)\n";
$a=$snap(); echo "NACHHER: ".json_encode($a,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
$run($root.'/_database/migrations/513_backfill_missing_migration_effects.sql'); echo "Lauf 2 ok\n";
echo "Lauf 2 identisch: ".($snap()==$a?'ja':'NEIN')."\n";
// Verhaltensprobe 283: Empfänger löschen -> Versandzeile bleibt mit NULL
$pdo->exec("DROP DATABASE `$db`"); echo "DB entfernt\n";
