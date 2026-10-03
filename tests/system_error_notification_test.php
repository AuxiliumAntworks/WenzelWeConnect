<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Core\ServerErrorMonitor;
use App\Services\SystemErrorNotificationService;

$root=sys_get_temp_dir().'/error-monitor-'.bin2hex(random_bytes(6));mkdir($root,0700);
$_ENV['SYSTEM_ERROR_MAIL_FROM']='system@example.test';
$_ENV['DB_PASSWORD']='private-database-password';
$_POST=['reason'=>'Private form content'];$_COOKIE=['session'=>'private-cookie'];
try {
    $exception=(static function(string $secret):Throwable { return new TypeError('UID failure private-database-password token=abc123 Private form content private-cookie https://example.test/?key=abcdef'); })('trace-secret');
    $report=ServerErrorMonitor::report($exception,null,['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/leads/show?id=617&token=secret&q=private'],['user_id'=>9]);
    $json=json_encode($report);
    foreach (['private-database-password','abc123','Private form content','private-cookie','trace-secret','example.test','?key=','q=private'] as $secret) mailCheck(!str_contains($json,$secret),'Diagnostics redact '.$secret);
    mailSame(['id'=>'617'],$report['identifiers'],'Only safe object identifiers');mailSame(9,$report['user_id'],'Actor ID retained');
    mailSame(TypeError::class,$report['type'],'Exception class');mailCheck(count($report['trace'])>0,'Structured trace present');
    mailCheck(!isset($report['trace'][0]['args']),'No arguments in trace');
    $wrapped=ServerErrorMonitor::report(new RuntimeException('Wrapped',0,new PDOException('Original failure')),null,[],[]);
    mailSame(PDOException::class,$wrapped['causes'][0]['type'],'Root cause retained for wrapped exceptions');
    mailCheck(!str_contains(ServerErrorMonitor::redact('SMTP-Fehler bei "cGFzc3dvcmQ="'),'cGFzc3dvcmQ='),'SMTP authentication commands are masked');
    foreach (['Authorization: Bearer abcdef-token','client_secret=abcdef-token'] as $message) mailCheck(!str_contains(ServerErrorMonitor::redact($message),'abcdef-token'),'Compound secret names and bearer credentials are masked');
    $postReport=ServerErrorMonitor::report(new RuntimeException('Save failed'),null,['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/tenders/edit'],[],['id'=>'42','tender_id'=>'42','title'=>'Private title','password'=>'Private password']);
    mailSame(['id'=>'42','tender_id'=>'42'],$postReport['identifiers'],'POST object identifiers identify save failures without form data');
    mailCheck(!str_contains(json_encode($postReport),'Private'),'POST content never copied');
    http_response_code(503);
    $unavailable=ServerErrorMonitor::report(null,null,[],[]);
    mailSame('HTTP 503',$unavailable['type'],'503 is not mislabeled as 500');
    mailSame(503,$unavailable['http_status'],'Actual status retained');
    http_response_code(200);
    $report['reference']='ERR-fixture-1';ServerErrorMonitor::spool($report,$root.'/outbox');
    $report['reference']='ERR-fixture-2';ServerErrorMonitor::spool($report,$root.'/outbox');
    $files=glob($root.'/outbox/*.json');mailSame(1,count($files),'Repeated incident grouped');
    $entry=json_decode(file_get_contents($files[0]),true);mailSame(2,$entry['occurrences'],'Occurrences retained');
    $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE users(id INTEGER,email TEXT,status TEXT); CREATE TABLE roles(id INTEGER,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)');
    $pdo->exec("INSERT INTO users VALUES(1,'sys@example.test','active'),(2,'super@example.test','active'),(3,'disabled@example.test','inactive'),(4,'alias@example.test','active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'),(3,'legacy','sysadmin'); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3)");
    mailSame(['sys@example.test','alias@example.test'],SystemErrorNotificationService::recipients($pdo),'Only active Sysadmins, including legacy name alias');
    $calls=[];$transport=static function(...$args)use(&$calls):bool{$calls[]=$args;return true;};
    mailSame(1,SystemErrorNotificationService::process($pdo,$root.'/outbox',$transport)['sent'],'Queued report sent');
    mailSame(1,count($calls),'One report mail');mailCheck(str_contains($calls[0][2],'ERR-fixture-2'),'Latest reference included');
    mailSame(0,SystemErrorNotificationService::process($pdo,$root.'/outbox',$transport)['sent'],'Already sent not repeated');
    $report['reference']='ERR-fixture-3';ServerErrorMonitor::spool($report,$root.'/outbox');
    $entry=json_decode(file_get_contents($files[0]),true);mailSame('pending',$entry['status'],'Further incidents are not lost after initial mail');mailCheck($entry['next_attempt']>time(),'Burst cooldown');
    $entry['next_attempt']=0;ServerErrorMonitor::writeEntry($files[0],$entry);
    mailSame(1,SystemErrorNotificationService::process($pdo,$root.'/outbox',static fn()=>false)['failed'],'Delivery rejection retained');
    $entry=json_decode(file_get_contents($files[0]),true);mailSame(1,$entry['attempts'],'Retry counted');mailCheck($entry['next_attempt']>time(),'Retry delayed');
    $entry['next_attempt']=0;ServerErrorMonitor::writeEntry($files[0],$entry);
    $_ENV['SYSTEM_ERROR_NOTIFICATION_EMAILS']='fallback@example.test';
    mailSame(1,SystemErrorNotificationService::process(null,$root.'/outbox',$transport)['sent'],'No PDO needed with explicit fallback configuration');
    mailSame(['fallback@example.test'],$calls[1][0],'Emergency recipients are configured explicitly');
        $unavailable['reference']='ERR-fixture-503';ServerErrorMonitor::spool($unavailable,$root.'/unavailable');
    mailSame(1,SystemErrorNotificationService::process(null,$root.'/unavailable',$transport)['sent'],'503 report delivered');
    mailSame('WeConnect Fehler 503 · ERR-fixture-503',$calls[count($calls)-1][1],'Mail subject uses actual HTTP status');
    $legacy=$report;unset($legacy['http_status']);$legacy['reference']='ERR-fixture-legacy';ServerErrorMonitor::spool($legacy,$root.'/legacy');
    SystemErrorNotificationService::process(null,$root.'/legacy',$transport);
    mailSame('WeConnect Fehler 500 · ERR-fixture-legacy',$calls[count($calls)-1][1],'Existing queued reports stay compatible');
    unset($_ENV['SYSTEM_ERROR_NOTIFICATION_EMAILS']);
    // Exercise actual installed process handlers, not just report-building methods.
    foreach (['exception','fatal','handled','normal'] as $mode) {
        $directory=$root.'/'.$mode;
        $process=proc_open([PHP_BINARY,__DIR__.'/support/server_error_worker.php',$mode,$directory],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $files=glob($directory.'/*.json') ?: [];
        mailSame($mode==='normal' ? 0 : 1,count($files),'Global capture for '.$mode);
        mailSame($mode==='normal' ? false : 'attempt', is_file($directory.'/dispatch.txt') ? file_get_contents($directory.'/dispatch.txt') : false,'Delivery attempted exactly once after capture for '.$mode);
        if (in_array($mode,['exception','fatal'],true)) mailCheck($exit!==0,'CLI errors have unsuccessful exit status');
        if ($files) { $data=json_decode(file_get_contents($files[0]),true);mailCheck(!str_contains(json_encode($data),'hidden-value'),'Global hook sanitizes data');mailCheck(str_starts_with($data['report']['reference'],'ERR-'),'Diagnostic reference'); }
    }
    foreach (['exception','fatal','handled','normal','retry'] as $mode) {
        $directory=$root.'/delivery-'.$mode;
        if ($mode==='retry') putenv('TEST_ERROR_NOTIFIER_FAIL=1');
        $process=proc_open([PHP_BINARY,__DIR__.'/support/server_error_delivery_worker.php',$mode==='retry'?'exception':$mode,$directory],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);proc_close($process);
        putenv('TEST_ERROR_NOTIFIER_FAIL');
        if ($mode==='normal') { mailCheck(!is_file($directory.'/mail.txt'),'Successful requests do not send mail'); continue; }
        $mail=json_decode(file_get_contents($directory.'/mail.txt'),true,512,JSON_THROW_ON_ERROR);
        mailSame(['sys@example.test'],$mail['recipients'],'Bootstrap delivers only to Sysadmin');
        mailCheck(str_contains($mail['body'],'"id": "42"') && str_contains($mail['body'],'/system/tenders/edit'),'Mail includes POST record and route');
        mailCheck(!str_contains($mail['body'],'test-secret-never-send'),'Automatic mail excludes secrets');
        $files=glob($directory.'/*.json');mailSame(1,count($files),'No recursive error report');
        $entry=json_decode(file_get_contents($files[0]),true);
        mailSame($mode==='retry'?'pending':'sent',$entry['status'],'Immediate delivery or queued retry');
        if ($mode==='retry') mailCheck($entry['next_attempt']>time(),'Failed immediate delivery scheduled for retry');
    }
    $front=file_get_contents(dirname(__DIR__).'/public/index.php');
    mailCheck(strpos($front,'ServerErrorMonitor::register')<strpos($front,"require __DIR__ . '/../app/bootstrap.php'"),'Monitor installed before bootstrap');
    echo "system error notification tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());rmdir($root);
}
