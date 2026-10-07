<?php
declare(strict_types=1);

// Case-specific repair test: only a marked, socket-only synthetic database.
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\')) require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
function check(bool $ok,string $message):void { if(!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid();
$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-smsresult_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-[a-z0-9_]+$~D',$runtime)===1,'Unsafe runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker missing');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database');
$db='weconnect_sms_repair_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY); INSERT INTO app_tenants VALUES(1); CREATE TABLE users(id INT UNSIGNED PRIMARY KEY); INSERT INTO users VALUES(15)');
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/385_tenant_sms.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO tenant_sms_messages(id,tenant_id,actor_id,request_id,contact_kind,contact_id,customer_id,recipient_name,recipient_mobile,sender,body,test_mode,created_at)
        VALUES(5,1,15,'747c4df7ad7bf64d0e65a096f87cc1f4','customer',1,1,'Synthetic','+43 664 0000001','Synthetic','Synthetic only',0,'2026-10-06 21:35:35')");
    $pdo->exec("INSERT INTO tenant_sms_audit(id,tenant_id,actor_id,action,subject_id,details,created_at) VALUES
        (15,1,15,'send_prepared',3248817,'{\"test_mode\":false}','2026-10-06 21:35:35'),
        (16,1,15,'send_result',3248817,'{\"status\":\"rejected\",\"provider_code\":4003}','2026-10-06 21:35:36')");
    $file=file_get_contents(dirname(__DIR__).'/_manual/sms-status-repair-20261006-213535.sql');
    $sql=explode('DELIMITER $$',$file,2)[1];
    $sql=explode('END$$',$sql,2)[0].'END';
    $run=static function()use($pdo,$sql):void {
        $stmt=$pdo->query($sql);
        do { $stmt->fetchAll(); } while($stmt->nextRowset());
        $stmt->closeCursor();
    };
    $reject=static function()use($run):void {
        try { $run(); } catch(PDOException $e) {
            check(str_contains($e->getMessage(),'SMS repair:')||str_contains($e->getMessage(),'synthetic audit failure'),'Unexpected error');
            return;
        }
        throw new RuntimeException('Expected guarded rejection');
    };
    $pdo->exec("UPDATE tenant_sms_messages SET status='accepted' WHERE id=5");
    $reject();check($pdo->query('SELECT status FROM tenant_sms_messages WHERE id=5')->fetchColumn()==='accepted','Existing result overwritten');
    $pdo->exec("UPDATE tenant_sms_messages SET status='uncertain',request_id=REPEAT('a',32) WHERE id=5");
    $reject();
    $pdo->exec("UPDATE tenant_sms_messages SET request_id='747c4df7ad7bf64d0e65a096f87cc1f4' WHERE id=5");
    $pdo->exec("UPDATE tenant_sms_audit SET details='{}' WHERE id=16");
    $reject();
    $pdo->exec("UPDATE tenant_sms_audit SET details='{\"status\":\"rejected\",\"provider_code\":4003}' WHERE id=16");
    $original=$pdo->query('SELECT * FROM tenant_sms_messages WHERE id=5')->fetch();
    $audit=$pdo->query('SELECT * FROM tenant_sms_audit ORDER BY id')->fetchAll();
    $pdo->exec("CREATE TRIGGER deny_repair_audit BEFORE INSERT ON tenant_sms_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    $reject();check($pdo->query('SELECT * FROM tenant_sms_messages WHERE id=5')->fetch()===$original,'Audit failure did not roll back status');
    $pdo->exec('DROP TRIGGER deny_repair_audit');
    $run();
    $corrected=$pdo->query('SELECT * FROM tenant_sms_messages WHERE id=5')->fetch();
    check($corrected['status']==='rejected'&&(int)$corrected['provider_code']===4003,'Known rejection not restored');
    foreach($original as $key=>$value) if(!in_array($key,['status','provider_code','updated_at'],true)) check($corrected[$key]===$value,'Historical field changed: '.$key);
    check($pdo->query('SELECT * FROM tenant_sms_audit WHERE id IN(15,16) ORDER BY id')->fetchAll()===$audit,'Source audit overwritten');
    $run();check((int)$pdo->query('SELECT COUNT(*) FROM tenant_sms_audit')->fetchColumn()===3,'Repair is not idempotent');
    check(!$pdo->inTransaction(),'Open repair transaction');
    echo "SMS historical repair: evidence guards, prior result protection, audit rollback, preserved history and idempotency passed. No transport.\n";
} finally {
    if($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
