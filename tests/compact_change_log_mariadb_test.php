<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
});
use App\Core\{Audit,AuditedPDO,CompactChangeLog,Database};
use App\Services\ChangeLogMaintenance;
function check(bool $condition,string $message): void { if (!$condition) { throw new RuntimeException($message); } }
$uid=posix_geteuid(); $runtime='/private/tmp/weconnect-mariadb-'.$uid.'-compactlogs';
check(!is_link($runtime) && fileowner($runtime)===$uid && trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated instance marker');
$pdo=new AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data') && (int)$server['isolated']===1 && $server['events']==='OFF','Isolated server');
$db='weconnect_compact_log_test_'.bin2hex(random_bytes(6)); $pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
    Audit::ensureChangeLogStorage($pdo);
    $pdo->exec('CREATE TABLE sample_records(id INT AUTO_INCREMENT PRIMARY KEY,name TEXT,body LONGTEXT,status VARCHAR(20),secret_token TEXT,updated_at DATETIME)');
    $pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type TEXT,entity_type TEXT,entity_id TEXT,ip_address TEXT,user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
    $pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=9000');
    $_SESSION['user_id']=17; $_SERVER['REQUEST_URI']='/sample?token=PRIVATE_URL'; $_SERVER['HTTP_USER_AGENT']='PRIVATE_AGENT'; $_SERVER['REMOTE_ADDR']='192.0.2.1'; $_SERVER['REQUEST_METHOD']='POST';
    $payload=str_repeat('PRIVATE_PAYLOAD',100000);
    $pdo->prepare('INSERT INTO sample_records(name,body,status,secret_token) VALUES(:name,:body,:status,:token)')->execute([':name'=>'PRIVATE_NAME',':body'=>$payload,':status'=>'draft',':token'=>'PRIVATE_TOKEN']);
    check($pdo->lastInsertIdForTable('sample_records')==='1','Business insert ID retained');
    $log=$pdo->query('SELECT * FROM change_logs ORDER BY id DESC LIMIT 1')->fetch();
    check((int)$log['user_id']===17 && $log['record_id']==='1','Actor and record retained');
    check(CompactChangeLog::decodeFields($log['changed_fields'])===['name','body','status'],'Insert names only, sensitive fields still excluded by SQL audit');
    foreach (['before_data','after_data','meta_data','url','method','ip_address','user_agent','reverted_by','reverted_at'] as $field) { check($log[$field]===null,'No payload in '.$field); }
    check(strlen(json_encode($log))<1000 && !str_contains(json_encode($log),'PRIVATE_'),'Large values never persisted');
    $pdo->prepare('UPDATE sample_records SET name=:name,body=:body WHERE id=:id')->execute([':name'=>'CHANGED_PRIVATE',':body'=>$payload,':id'=>1]);
    $fields=$pdo->query('SELECT changed_fields FROM change_logs ORDER BY id DESC LIMIT 1')->fetchColumn();
    check(CompactChangeLog::decodeFields($fields)===['name'],'Unchanged assigned fields excluded');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn();
    $pdo->prepare('UPDATE sample_records SET name=:name WHERE id=:id')->execute([':name'=>'CHANGED_PRIVATE',':id'=>1]);
    check((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()===$count,'No-op omitted');
    $pdo->exec("INSERT IGNORE INTO sample_records(id,name) VALUES(1,'IGNORED_PRIVATE')");
    check((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()===$count,'Ignored insert omitted');
    $pdo->beginTransaction(); $pdo->exec("UPDATE sample_records SET status='sent' WHERE id=1"); $pdo->rollBack();
    check((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()===$count,'Transactional rollback includes log');
    Audit::change('sample','1',['body'=>'PRIVATE_OLD'],['body'=>$payload],17,'sample.changed',['sql'=>$payload,'params'=>['x'=>$payload],'note'=>$payload,'table_name'=>'sample_records','record_id'=>'1']);
    $manual=$pdo->query('SELECT * FROM change_logs ORDER BY id DESC LIMIT 1')->fetch();
    check($manual['changed_fields']==='["body"]' && $manual['meta_data']===null && $manual['before_data']===null,'Manual changes use compact writer');
    Audit::log('test.event',17,'sample','1',['message'=>'Original event']);
    check($pdo->query('SELECT message FROM audit_logs')->fetchColumn()==='Original event','Separate event audit retained');
    $pdo->exec('DELETE FROM sample_records WHERE id=1');
    check(in_array('body',CompactChangeLog::decodeFields($pdo->query('SELECT changed_fields FROM change_logs ORDER BY id DESC LIMIT 1')->fetchColumn()),true),'Deleted field names retained');
    check(!Audit::restore(9000,17),'Legacy restore disabled');
    foreach (['exec','query'] as $method) {
        $pdo->$method("INSERT INTO sample_records(name,status) VALUES('PRIVATE_".$method."','draft')");
        $last=$pdo->query('SELECT record_id,changed_fields FROM change_logs ORDER BY id DESC LIMIT 1')->fetch();
        check($last['record_id']===$pdo->lastInsertIdForTable('sample_records') && $last['changed_fields']==='["name","status"]','Insert identity via '.$method);
    }


    $service=new ChangeLogMaintenance($pdo); $cutoff=$service->cutoff();
    $legacy=$pdo->prepare('INSERT INTO change_logs(user_id,event_type,table_name,record_id,created_at,before_data,after_data,changed_fields,meta_data,url) VALUES(17,"change.updated","sample_records","99",:created,:before,:after,:fields,:meta,:url)');
    $insert=function(string $date,string $fields) use($legacy,$pdo):int { $legacy->execute([':created'=>$date,':before'=>'{"name":"PRIVATE_BEFORE"}',':after'=>'{"name":"PRIVATE_AFTER"}',':fields'=>$fields,':meta'=>'PRIVATE_META',':url'=>'PRIVATE_URL']);return (int)$pdo->lastInsertId(); };
    $old=$insert(date('Y-m-d H:i:s',strtotime($cutoff)-1),'{"name":{"before":"PRIVATE_BEFORE","after":"PRIVATE_AFTER"}}');
    $boundary=$insert($cutoff,'{"name":{"before":"PRIVATE_BEFORE","after":"PRIVATE_AFTER"}}');
    $malformed=$insert($cutoff,'not json PRIVATE_DATA');
    $throughId=(int)$pdo->query('SELECT MAX(id) FROM change_logs')->fetchColumn();
    $new=$insert($cutoff,'{"status":{"old":"draft","new":"sent"}}');
    check($service->deleteExpiredBatch($cutoff,1)===1,'Bounded old deletion');
    check($service->deleteExpiredBatch($cutoff,1)===0,'Boundary timestamp retained');
    $after=0; do { $result=$service->compactBatch($after,$throughId,$cutoff,2); $after=$result['after_id']; } while (!$result['done']);
    $rows=$pdo->query('SELECT * FROM change_logs WHERE id<='.$throughId)->fetchAll();
    foreach($rows as $row) { check($row['before_data']===null && $row['after_data']===null && $row['meta_data']===null && $row['url']===null,'Legacy values cleared');check(!str_contains(json_encode($row),'PRIVATE_'),'No legacy value leak'); }
    check($pdo->query('SELECT changed_fields FROM change_logs WHERE id='.$boundary)->fetchColumn()==='["name"]','Legacy field map converted');
    check($pdo->query('SELECT changed_fields FROM change_logs WHERE id='.$malformed)->fetchColumn()==='[]','Malformed values erased');
    check($pdo->query('SELECT before_data FROM change_logs WHERE id='.$new)->fetchColumn()!==null,'Concurrent rows beyond watermark untouched');
    check($service->compactBatch($throughId,$throughId,$cutoff)['done'],'Resume at completed cursor');
    $pdo->exec("CREATE TRIGGER reject_compaction BEFORE UPDATE ON change_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback'");
    try { $service->compactBatch($throughId,$new,$cutoff); throw new RuntimeException('Expected failure'); }
    catch(PDOException $expected) { check(!$pdo->inTransaction(),'Failed batch rolled back'); }
    check($pdo->query('SELECT before_data FROM change_logs WHERE id='.$new)->fetchColumn()!==null,'Failed batch retains source');
    $pdo->exec('DROP TRIGGER reject_compaction');
    $service->compactBatch($throughId,$new,$cutoff);
    check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===1,'Cleanup does not touch audit_logs');
    $pdo->beginTransaction();
    try { $service->deleteExpiredBatch($cutoff); throw new RuntimeException('Expected transaction rejection'); } catch(LogicException $expected) { $pdo->rollBack(); }
    $identifiers=$pdo->query('SELECT id FROM change_logs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET SESSION lock_wait_timeout=2');
    $pdo->exec('ALTER TABLE change_logs FORCE, ALGORITHM=INPLACE, LOCK=NONE');
    check($pdo->query('SELECT id FROM change_logs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===$identifiers,'Online rebuild retains compact records and IDs');
    // Missing change_logs must never move large snapshots into audit_logs.
    $pdo->exec('DROP TABLE change_logs');
    Audit::change('sample','1',null,['body'=>$payload],17);
    check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===1,'No payload fallback');
    echo "Compact audit MariaDB: CRUD, actual diffs, manual writes, no-op, payload exclusion, separate audit, IDs, atomic rollback, 30-day boundary, resume, watermark, failed cleanup and restore rejection passed.\n";
} finally {
    if($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
