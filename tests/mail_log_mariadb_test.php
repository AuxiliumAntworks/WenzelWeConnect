<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/mail_log_isolation.php';
use App\Services\{MailLogService as Log,MailMessage};
function mailDbCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
mailDbCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Runtime ownership');
mailDbCheck(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$pdo=new PDO($dsn,posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
mailDbCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$database='weconnect_mail_log_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $sql=file_get_contents(__DIR__.'/../_database/migrations/365_mail_logs.sql');
    foreach ([1,2] as $_) foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) $pdo->exec($statement);
    $log=new Log(indexWriter:static fn(array $row)=>Log::store($pdo,$row));
    $_SESSION=['user_id'=>42,'tenant_workspace'=>['actor'=>42,'tenant'=>7]];
    $mail=new MailMessage('to@example.test','Grüße 100%_test','Vollständiger Text','from@example.test','','','cc@example.test','hidden@example.test');
    for($i=0;$i<55;$i++) $log->send($mail,'php_mail',static fn()=>true);
    $_SESSION=['user_id'=>43,'tenant_workspace'=>['actor'=>43,'tenant'=>8]];
    $log->send(new MailMessage('other@example.test','Andere Mail','Body','other-sender@example.test','',''),'smtp',static fn()=>false);
    $data=$log->pageData($pdo,[]);
    mailDbCheck($data['total']===56&&count($data['rows'])===50&&$data['hasMore'],'First page and total');
    $second=$log->pageData($pdo,['before_id'=>(string)$data['nextBeforeId']]);
    mailDbCheck(count($second['rows'])===6&&!$second['hasMore']&&$second['total']===56,'Cursor page and stable total');
    mailDbCheck(count(array_unique(array_column([...$data['rows'],...$second['rows']],'id')))===56,'No duplicate pagination');
    $filtered=$log->pageData($pdo,['q'=>'hidden@example.test','tenant_id'=>'7','status'=>'accepted']);
    mailDbCheck($filtered['total']===55,'Search includes BCC with combined filters');
    mailDbCheck($log->pageData($pdo,['q'=>'100%_test'])['total']===55,'Literal percent/underscore search');
    mailDbCheck($log->pageData($pdo,['q'=>"' OR 1=1 --"])['total']===0,'SQL injection');
    mailDbCheck($log->pageData($pdo,['status'=>[],'before_id'=>[],'tenant_id'=>[],'q'=>[]])['total']===56,'Malformed filters');
    mailDbCheck($log->pageData($pdo,['status'=>'rejected'])['total']===1,'Negative status filter');
    $entry=$log->read($data['rows'][0]['log_key']);
    // Reindex is idempotent and a stale pending snapshot cannot overwrite completion.
    Log::store($pdo,$entry); $entry['status']='pending';$entry['finished_at']=null;Log::store($pdo,$entry);
    mailDbCheck($log->pageData($pdo,['status'=>'rejected'])['total']===1&&$log->pageData($pdo,[])['total']===56,'Reindex idempotence and stale write');
    $pdo->exec('DELETE FROM mail_logs');
    foreach(glob($log->root().'/*/*.json') as $file)Log::store($pdo,$log->read(basename($file,'.json')));
    mailDbCheck($log->pageData($pdo,[])['total']===56,'Complete index rebuild from archive');
    // SQL writes in a rolled-back business transaction do not erase private message archives.
    $pdo->beginTransaction();$log->send($mail,'smtp',static fn()=>true);$pdo->rollBack();
    mailDbCheck(count(glob($log->root().'/*/*.json'))===57&&$log->pageData($pdo,[])['total']===56,'Archive survives transaction rollback');
    echo "Mail log MariaDB: migration, complete rebuild, filters, BCC search, pagination and rollback passed.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
