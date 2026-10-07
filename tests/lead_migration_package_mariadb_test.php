<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Database/LeadMigrationPackage.php';
use App\Database\MigrationRunner;
use App\Database\LeadMigrationPackage;
function packageCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime=getenv('WECONNECT_LEAD_TEST_RUNTIME')?:'';
packageCheck(str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid.'-'),'Unsafe runtime');
packageCheck(is_dir($runtime)&&!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance missing');
$connect=static fn()=>new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo=$connect();$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
packageCheck(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$dir=sys_get_temp_dir().'/weconnect-lead-package-'.bin2hex(random_bytes(6));mkdir($dir,0700);
foreach(LeadMigrationPackage::FILES as $name)copy(dirname(__DIR__).'/_database/migrations/'.$name,$dir.'/'.$name);
file_put_contents($dir.'/001_unrelated.sql',"SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unrelated migration must not run';");
try{
foreach(['fresh','existing'] as $scenario){
    $db='weconnect_lead_package_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb3');
    try{
        $pdo->exec('USE `'.$db.'`');
        $pdo->exec('CREATE TABLE leads(id BIGINT UNSIGNED PRIMARY KEY,content TEXT,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $pdo->exec("INSERT INTO leads VALUES(1,'Existing business content','2020-01-01')");
        $pdo->exec('CREATE TABLE lead_outlook_inbox(id BIGINT PRIMARY KEY,user_id INT,calendar_id VARCHAR(190),outlook_event_id VARCHAR(190),UNIQUE KEY uq_lead_outlook_inbox_event(user_id,calendar_id,outlook_event_id)) ENGINE=InnoDB');
        $pdo->exec("INSERT INTO lead_outlook_inbox VALUES(1,1,'calendar','event')");
        $pdo->exec('CREATE TABLE lead_follow_up_outlook_events(id BIGINT PRIMARY KEY,content VARCHAR(50)) ENGINE=InnoDB');
        $pdo->exec("INSERT INTO lead_follow_up_outlook_events VALUES(1,'reminder')");
        $pdo->exec('CREATE TABLE lead_calendar_sync_states(id BIGINT PRIMARY KEY,user_id INT,UNIQUE KEY uq_lead_calendar_sync_state_user(user_id)) ENGINE=InnoDB');
        $pdo->exec('INSERT INTO lead_calendar_sync_states VALUES(1,1)');
        $pdo->exec('CREATE TABLE lead_calendar_subscriptions(id BIGINT PRIMARY KEY,user_id INT,UNIQUE KEY uq_lead_calendar_subscription_user(user_id)) ENGINE=InnoDB');
        $pdo->exec('INSERT INTO lead_calendar_subscriptions VALUES(1,1)');
        $pdo->exec('CREATE TABLE lead_email_imports(id BIGINT PRIMARY KEY,lead_id BIGINT,graph_message_id VARCHAR(190),UNIQUE KEY uq_lead_email_imports_lead_graph(lead_id,graph_message_id)) ENGINE=InnoDB');
        $pdo->exec("INSERT INTO lead_email_imports VALUES(1,1,'message')");
        $before=$pdo->query('SELECT id,content,updated_at FROM leads')->fetchAll();
        $runner=new MigrationRunner($pdo,$dir);
        if($scenario==='existing'){
            foreach(array_slice(LeadMigrationPackage::FILES,0,6) as $name)foreach(MigrationRunner::splitStatements(file_get_contents($dir.'/'.$name)) as $sql)$pdo->exec($sql);
            $runner->ensureTable();$pdo->exec("INSERT INTO schema_migrations VALUES('old-external.sql',REPEAT('a',64),5,12,'2020-01-01')");
        }
        $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
        packageCheck(count($runner->migrateSelected(LeadMigrationPackage::FILES,true))===7,'Read-only package preview failed');
        $pdo->commit();
        $lock=$connect();$lock->query("SELECT GET_LOCK('wenzel_weconnect_schema_migrations',0)")->fetchColumn();
        try{
            try{$runner->migrateSelected(LeadMigrationPackage::FILES);throw new RuntimeException('Concurrent migration was allowed');}
            catch(RuntimeException $error){packageCheck(str_contains($error->getMessage(),'Lock'),'Unexpected lock test error');}
        }finally{$lock->query("SELECT RELEASE_LOCK('wenzel_weconnect_schema_migrations')")->fetchColumn();$lock=null;}
        packageCheck(count($runner->migrateSelected(LeadMigrationPackage::FILES))===7,'Package did not journal all seven migrations');
        packageCheck($runner->migrateSelected(LeadMigrationPackage::FILES)===[],'Second execution not empty');
        packageCheck($pdo->query('SELECT id,content,updated_at FROM leads')->fetchAll()===$before,'Lead content or timestamp changed');
        packageCheck($pdo->query('SELECT tenant_id FROM leads')->fetchColumn()===null,'Schema run assigned lead ownership');
        packageCheck((int)$pdo->query('SELECT COUNT(*) FROM tenant_lead_ownership_audit')->fetchColumn()===0,'Schema run backfilled audit');
        $hashes=$pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('tenant_lead_microsoft_sources','tenant_lead_microsoft_bindings') AND COLUMN_NAME IN ('source_hash','binding_hash')")->fetchAll(PDO::FETCH_COLUMN);
        packageCheck(count($hashes)===3&&array_unique($hashes)===['ascii_bin'],'Source hashes changed charset');
        $pdo->prepare('INSERT INTO tenant_lead_microsoft_audit(user_id,actor_id,before_values,after_values) VALUES(1,1,?,?)')->execute(['{"calendar":"📅"}','{"calendar":"📅 unchanged"}']);
        packageCheck(str_contains((string)$pdo->query('SELECT before_values FROM tenant_lead_microsoft_audit')->fetchColumn(),'📅'),'Unicode audit lost');
        foreach(['lead_outlook_inbox','lead_follow_up_outlook_events','lead_calendar_sync_states','lead_calendar_subscriptions'] as $table)packageCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE binding_id=0')->fetchColumn()===1,'Legacy binding changed');
        packageCheck((int)$pdo->query('SELECT COUNT(*) FROM lead_email_imports WHERE source_binding_id=0')->fetchColumn()===1,'Legacy mail source changed');
        if($scenario==='existing')packageCheck((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE migration='old-external.sql' AND batch=5 AND execution_ms=12 AND executed_at='2020-01-01'")->fetchColumn()===1,'Historical record changed');
        echo 'Lead schema package '.$scenario.": read-only preview, shared lock, exact seven files, repeat, history and data preservation passed.\n";
    }finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
