<?php
declare(strict_types=1);
// Synthetic socket-only database; never loads .env or application bootstrap.
require dirname(__DIR__).'/app/Database/MigrationRunner.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
if(is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Isolated database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db='test_advisor_labels_'.getmypid();$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
try{
 foreach(['roles','tenant_roles','wenzel_contact_roles','wenzel_contact_departments'] as $table){
  $pdo->exec("CREATE TABLE $table (id INT PRIMARY KEY, code VARCHAR(100), name VARCHAR(190), is_active INT) ENGINE=InnoDB");
  $pdo->exec("INSERT INTO $table VALUES (1,'sales_external','Außendienst',1),(2,'custom','Team West',0)");
 }
 foreach(['permissions','offer_settings','offer_block_categories','offer_blocks'] as $table){
  $pdo->exec("CREATE TABLE $table (id INT PRIMARY KEY, name VARCHAR(190), label VARCHAR(190), description TEXT, setting_key VARCHAR(100), setting_value TEXT) ENGINE=InnoDB");
  $pdo->exec("INSERT INTO $table VALUES (1,'Außendienst-Zuordnung','Außendienst-Reminder','Information des Außendienstes','offer_sales_reminder_eyebrow','Außendienst'),(2,'Individuell','Individuell','Unverändert','offer_sales_reminder_body','Individuelle Außendienstnachricht {mandant_aussendienst_name}')");
 }
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO tenant_mail_templates(tenant_id,values_json,revision) VALUES (0,JSON_OBJECT('offer_sales_reminder_eyebrow','Außendienst','offer_sales_reminder_body','Text {mandant_aussendienst_name}'),3),(2,JSON_OBJECT('offer_sales_reminder_eyebrow','Eigenes Team'),8)");
 $pdo->exec('CREATE TABLE preserved (id INT PRIMARY KEY, rights_json TEXT, assignment_json TEXT, historic_pdf TEXT) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO preserved VALUES (1,'{\"sales_external\":1,\"sysadmin\":1}','{\"sales\":[8]}','Außendienst historische PDF')");
 $snapshot=static function()use($pdo):array{$out=[];foreach(['roles','tenant_roles','wenzel_contact_roles','wenzel_contact_departments','permissions','offer_settings','offer_block_categories','offer_blocks','tenant_mail_templates','tenant_mail_template_audit','preserved'] as $table)$out[$table]=$pdo->query("SELECT * FROM $table ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC);return $out;};
 $before=$snapshot();$sqls=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/415_customer_advisor_labels.sql'));
 foreach($sqls as $sql)$pdo->exec($sql);
 $after=$snapshot();
 foreach(['roles','tenant_roles','wenzel_contact_roles','wenzel_contact_departments'] as $table){$expected=$before[$table];$expected[0]['name']='Kundenbetreuer';$assert($after[$table]===$expected,$table.' identity/activity changed');}
 $assert($after['preserved']===$before['preserved'],'Rights, assignments or history changed');
 $assert($after['offer_settings'][0]['setting_value']==='Kundenbetreuer','Default mail badge not renamed');
 $assert($after['offer_settings'][1]===$before['offer_settings'][1],'Individual mail template changed');
 $assert($after['tenant_mail_templates'][1]===$before['tenant_mail_templates'][1],'Other tenant/custom badge changed');
 $value=json_decode($after['tenant_mail_templates'][0]['values_json'],true,512,JSON_THROW_ON_ERROR);
 $assert($value['offer_sales_reminder_eyebrow']==='Kundenbetreuer'&&$value['offer_sales_reminder_body']==='Text {mandant_aussendienst_name}','Tenant body/placeholder changed');
 $assert((int)$after['tenant_mail_templates'][0]['revision']===4&&count($after['tenant_mail_template_audit'])===1,'Revision/audit missing');
 $assert($after['tenant_mail_template_audit'][0]['before_values']===$before['tenant_mail_templates'][0]['values_json']&&$after['tenant_mail_template_audit'][0]['after_values']===$after['tenant_mail_templates'][0]['values_json'],'Audit snapshot mismatch');
 foreach($sqls as $sql)$pdo->exec($sql);
 $assert($snapshot()===$after,'Repeated migration changed data or added audit');
 // Audit failure must roll back all labels together, never leave a partial rename.
 $pdo->exec("UPDATE roles SET name='Außendienst' WHERE id=1");
 $pdo->exec("UPDATE tenant_mail_templates SET values_json=JSON_SET(values_json,'$.offer_sales_reminder_eyebrow','Außendienst') WHERE tenant_id=0");
 $prior=$snapshot();$pdo->exec("CREATE TRIGGER reject_advisor_audit BEFORE INSERT ON tenant_mail_template_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 $failed=false;try{foreach($sqls as $sql)$pdo->exec($sql);}catch(PDOException){$failed=true;if($pdo->inTransaction())$pdo->rollBack();}
 $assert($failed&&$snapshot()===$prior,'Failure did not preserve original labels');
 echo "customer advisor labels migration: rename, identity, isolation, history, revision, audit, idempotency and rollback passed\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
