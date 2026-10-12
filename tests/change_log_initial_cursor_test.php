<?php
declare(strict_types=1);
define('WC_CHANGE_LOG_CURSOR_TEST_ONLY',true);
require dirname(__DIR__).'/tools/change-log-initial-cleanup.php';
function verify(bool $ok,string $reason):void{if(!$ok){throw new RuntimeException($reason);}}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-compactlogs';
verify(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir,@@skip_networking')->fetch(PDO::FETCH_NUM);verify(realpath($server[0])===realpath($runtime.'/data')&&(int)$server[1]===1,'Isolated server');
$db='weconnect_cursor_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
 $pdo->exec('USE `'.$db.'`');$pdo->exec('CREATE TABLE change_logs(id BIGINT PRIMARY KEY,created_at DATETIME NOT NULL,body LONGTEXT) ENGINE=InnoDB');
 $insert=$pdo->prepare('INSERT INTO change_logs VALUES(?,?,?)');
 for($id=1;$id<=1200;$id++){$insert->execute([$id,$id%3===0?'2026-10-01 00:00:00':($id%2?'2026-08-01 00:00:00':'2026-07-01 00:00:00'),str_repeat('synthetic',10)]);}
 $insert->execute([1201,'2026-09-07 12:00:00','boundary']);$insert->execute([1300,'2026-08-01 00:00:00','beyond watermark']);
 $first=changeLogDeleteCursorBatch($pdo,'2026-09-07 12:00:00',0,1201);verify($first['deleted']===500&&!$first['done'],'First bounded batch');
 $second=changeLogDeleteCursorBatch($pdo,'2026-09-07 12:00:00',$first['after_id'],1201);verify($second['deleted']===300&&$second['done'],'Resume finds remaining expired despite nonmonotonic dates');
 verify((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()===402,'Recent/boundary/new entries retained');
 verify(changeLogDeleteCursorBatch($pdo,'2026-09-07 12:00:00',0,1201)['deleted']===0,'Repeat idempotent');
 $pdo->exec("CREATE TRIGGER reject_delete BEFORE DELETE ON change_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback'");
 try{changeLogDeleteCursorBatch($pdo,'2026-09-07 12:00:00',1201,1300);throw new RuntimeException('Expected failure');}catch(PDOException $expected){verify(!$pdo->inTransaction(),'Rollback ends transaction');}
 verify((int)$pdo->query('SELECT COUNT(*) FROM change_logs WHERE id=1300')->fetchColumn()===1,'Failed batch retained');
 echo "Initial cursor cleanup: 500-row cap, nonmonotonic dates, 30-day boundary, resume, repeat, watermark and rollback passed.\n";
}finally{if($pdo->inTransaction()){$pdo->rollBack();}$pdo->exec('DROP DATABASE `'.$db.'`');}
