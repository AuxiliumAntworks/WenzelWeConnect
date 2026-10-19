<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void {if(str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Services\CustomerTenderOriginals;
$testChecks=0;
function check(bool $ok,string $message):void {global $testChecks;$testChecks++;if(!$ok)throw new RuntimeException($message);}
function denied(callable $fn,string $message):void {global $testChecks;$testChecks++;try{$fn();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Expected refusal: '.$message);}
$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.posix_geteuid();
check(preg_match('~^/private/tmp/weconnect-mariadb-'.posix_geteuid().'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Isolated runtime path');
check(!is_link($runtime)&&fileowner($runtime)===posix_geteuid()&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated instance marker');
$pdoClass=getenv('WECONNECT_DOCUMENT_AUDITED_TEST')==='1'?App\Core\AuditedPDO::class:PDO::class;
$pdo=new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Synthetic socket-only server');
$db='customer_originals_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);
$root=sys_get_temp_dir().'/'.$db;mkdir($root,0700);
$service=new CustomerTenderOriginals($pdo,$root);
try {
 require __DIR__.'/support/customer_original_schema.php';customerOriginalSchema($pdo);
 if($pdo instanceof App\Core\AuditedPDO){App\Core\Audit::ensureChangeLogStorage($pdo);$pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=900000');}
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/410_customer_tender_originals.sql');
 check($service->ready(),'Schema available');
 check(CustomerTenderOriginals::years('2027, 2026; 2027')===[2026,2027],'Sorted unique years');
 foreach(['','26','2026-2028','0000','2026, xx',[],str_repeat('1',1001)] as $bad)denied(fn()=>CustomerTenderOriginals::years($bad),'Invalid years');
 $files=[['name'=>'requirements.txt','bytes'=>'Original content for testing'],['name'=>'pricing.csv','bytes'=>"country,price\nAT,1\n"]];$request=bin2hex(random_bytes(16));
 $ids=$service->upload(2,1,1,$request,$files,'2026, 2027');
 check(count($ids)===2&&count($service->listing(3,1,1))===2,'Store/reload and reader listing');
 check($service->upload(2,1,1,$request,$files,'2026,2027')===$ids,'Upload idempotence');
 check($service->download(3,1,1,$ids[0])['bytes']===$files[0]['bytes'],'Immutable download');
 denied(fn()=>$service->upload(2,1,1,$request,$files,'2028'),'Changed replay');
 denied(fn()=>$service->upload(3,1,1,bin2hex(random_bytes(16)),$files,'2026'),'Reader write');
 denied(fn()=>$service->upload(4,1,1,bin2hex(random_bytes(16)),$files,'2026'),'Locked writer');
 denied(fn()=>$service->listing(5,1,1),'Superadmin without grant');
 denied(fn()=>$service->download(2,2,1,$ids[0]),'Foreign tenant');
 denied(fn()=>$service->download(1,2,1,$ids[0]),'Sysadmin cannot mismatch tenant');
 denied(fn()=>$service->download(2,1,2,$ids[0]),'Wrong customer');
 $key=bin2hex(random_bytes(16));$service->updateYears(2,1,1,$ids[0],1,$key,'2026,2027,2028');
 $service->updateYears(2,1,1,$ids[0],1,$key,'2026,2027,2028');
 check($service->document(2,1,1,$ids[0])['years']===[2026,2027,2028],'Later years persist');
 check($service->download(2,1,1,$ids[0])['bytes']===$files[0]['bytes'],'Years preserve bytes');
 denied(fn()=>$service->updateYears(2,1,1,$ids[0],1,bin2hex(random_bytes(16)),'2029'),'Concurrent stale form');
 $adminIds=$service->upload(1,2,2,bin2hex(random_bytes(16)),$files,'2029');check(count($adminIds)===2,'Sysadmin without membership');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$service->download(1,2,2,$adminIds[0]),'Sysadmin revocation read');denied(fn()=>$service->updateYears(1,2,2,$adminIds[0],1,bin2hex(random_bytes(16)),'2030'),'Sysadmin revocation write');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");denied(fn()=>$service->listing(1,2,2),'Locked Sysadmin');$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,1,'documents',0)");denied(fn()=>$service->download(2,1,1,$ids[0]),'Revoked normal read');denied(fn()=>$service->updateYears(2,1,1,$ids[0],2,bin2hex(random_bytes(16)),'2030'),'Revoked normal write');$pdo->exec('DELETE FROM tenant_user_permission_overrides');
 $before=count(glob($root.'/storage/customer_tender_originals/*'));$rows=(int)$pdo->query('SELECT COUNT(*) FROM customer_tender_originals')->fetchColumn();
 $pdo->exec("CREATE TRIGGER fail_original_audit BEFORE INSERT ON customer_tender_original_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 try{$service->upload(2,1,1,bin2hex(random_bytes(16)),$files,'2030');throw new RuntimeException('Expected audit failure');}catch(PDOException){}
 check(count(glob($root.'/storage/customer_tender_originals/*'))===$before&&(int)$pdo->query('SELECT COUNT(*) FROM customer_tender_originals')->fetchColumn()===$rows,'Atomic upload rollback and file cleanup');
 try{$service->updateYears(2,1,1,$ids[0],2,bin2hex(random_bytes(16)),'2030');throw new RuntimeException('Expected audit failure');}catch(PDOException){}
 check($service->document(2,1,1,$ids[0])['years']===[2026,2027,2028],'Atomic years rollback');$pdo->exec('DROP TRIGGER fail_original_audit');
 require __DIR__.'/support/customer_original_selection_cases.php';
 $rows=(int)$pdo->query('SELECT COUNT(*) FROM customer_tender_originals')->fetchColumn();
 $row=$service->document(2,1,1,$ids[0]);$path=$root.'/storage/customer_tender_originals/'.$row['storage_key'].'.bin';chmod($path,0600);file_put_contents($path,'tampered');denied(fn()=>$service->download(2,1,1,$ids[0]),'Tampered file');unlink($path);file_put_contents($root.'/outside',$files[0]['bytes']);symlink($root.'/outside',$path);denied(fn()=>$service->download(2,1,1,$ids[0]),'Symlink file');unlink($path);
 $pdo->exec($migration);check((int)$pdo->query('SELECT COUNT(*) FROM customer_tender_originals')->fetchColumn()===$rows,'Repeat migration keeps data');
 echo "Checks: $testChecks; audited adapter: ".($pdo instanceof App\Core\AuditedPDO?'yes':'no')."\n";
 echo "PASS: customer original upload/reload, multiple/later years, downloads, replay, conflicts, tenant/customer/role boundaries, live Sysadmin, audit rollback, integrity, repeat migration\n";
} finally {
 if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE '.$db);
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
}
