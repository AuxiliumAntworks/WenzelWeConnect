<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_operations_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");$pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked')");
    foreach(['tenant-foundation.sql','tenant-domains.sql','tenant-operation-settings.sql','tenant-mail-m365-connections.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec('CREATE TABLE offers(offer_number VARCHAR(100) UNIQUE)');$pdo->exec('CREATE TABLE customers(main_customer_number VARCHAR(100) UNIQUE)');$pdo->exec('CREATE TABLE cooperation_agreements(agreement_number VARCHAR(100) UNIQUE)');
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $defaults=App\Tenancy\TenantMailCatalog::defaults();
    foreach([1,2] as $tenant) {
        $s=$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)');$s->execute([$tenant,json_encode($defaults)]);
        foreach(['mail','numbering'] as $area){$s=$pdo->prepare('INSERT INTO tenant_operation_permissions VALUES(1,?,?,1)');$s->execute([$tenant,$area]);}
        foreach(['offers'=>'AN','customers'=>'K','cooperations'=>'KV'] as $kind=>$pre){$s=$pdo->prepare('INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format) VALUES(?,?,?,?)');$s->execute([$tenant,$kind,($tenant===1?'':'GM-').$pre,'{prefix}{yy}-{number:5}']);}
    }
    $pdo->exec("INSERT INTO tenant_operation_permissions VALUES(2,2,'mail',1),(3,1,'mail',1)");
    $_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));$_ENV['APP_ENV']='local';
    $service=new App\Tenancy\TenantOperationSettings($pdo);
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);};
    $fails(fn()=>$service->load(2,1,'mail'),DomainException::class);$fails(fn()=>$service->load(3,1,'mail'),DomainException::class);$fails(fn()=>$service->proposeCopy(2,2),DomainException::class);
    $mail=$defaults;$mail['transport']='smtp';$mail['from_email']='sender@example.invalid';$mail['smtp_host']='smtp.example.invalid';$mail['smtp_username']='user';
    $proposal=$service->proposeMail(1,1,$mail,'synthetic-secret-1');$service->save(1,1,'mail','0',$proposal);
    repairAssert($service->load(1,1,'mail')['hasPassword'],'Secret missing');
    $audit=(string)$pdo->query('SELECT CONCAT(before_values,after_values) FROM tenant_operation_audit ORDER BY id DESC LIMIT 1')->fetchColumn();
    repairAssert(!str_contains($audit,'synthetic-secret-1')&&!str_contains($audit,$proposal['secret']),'Secret leaked into audit');
    $fails(fn()=>App\Tenancy\TenantMailSecret::decrypt(2,$proposal['secret']),RuntimeException::class);
    $copy=$service->proposeCopy(1,2);$service->save(1,2,'mail','0',$copy);
    repairAssert(!$service->load(1,2,'mail')['hasPassword'],'Copy shared credentials');
    $message=new App\Services\MailMessage('recipient@example.invalid','Test','Body','forged@example.invalid','Forged','');
    $fails(fn()=>App\Tenancy\TenantMailDelivery::prepare($pdo,2,$message),RuntimeException::class);
    $prepared=App\Tenancy\TenantMailDelivery::prepare($pdo,1,$message);
    repairAssert($prepared['message']->fromEmail==='sender@example.invalid'&&$prepared['smtp']['password']==='synthetic-secret-1','Tenant transport used global or caller identity');
    repairAssert($prepared['message']->tenantId===1,'Mail log lost explicit tenant context');
    $fails(fn()=>App\Services\MailDeliveryService::forTenant($pdo,1,$message),RuntimeException::class);
    $mail['smtp_host']='other.example.invalid';$change=$service->proposeMail(1,1,$mail);$service->save(1,1,'mail','1',$change);
    repairAssert(!$service->load(1,1,'mail')['hasPassword'],'Connection change retained old credential');
    $fails(fn()=>$service->save(1,2,'mail','1',$copy),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$service->proposeMail(1,1,array_replace($mail,['from_email'=>"bad\r\nBcc: secret@example.invalid"])),InvalidArgumentException::class);
    $fails(fn()=>App\Tenancy\TenantNumberService::validate(str_repeat('A',24),'{prefix}'.str_repeat('-',65).'{number:5}'),InvalidArgumentException::class);
    $number='AN'.date('y').'-00001';$s=$pdo->prepare('INSERT INTO offers VALUES(?)');$s->execute([$number]);
    $a=App\Services\OfferNumberService::reserve($pdo,null,1);$b=App\Services\OfferNumberService::reserve($pdo,null,2);
    repairAssert($a==='AN'.date('y').'-00002'&&$b==='GM-AN'.date('y').'-00001','Independent counters / legacy collision failed');
    $pdo->beginTransaction();$temporary=App\Tenancy\TenantNumberService::reserve($pdo,1,'offers');$pdo->rollBack();
    repairAssert(App\Tenancy\TenantNumberService::reserve($pdo,1,'offers')===$temporary,'Outer transaction did not roll back reservation');
    $panel=$service->load(1,1,'numbering');$values=$panel['values'];foreach($values as &$row)unset($row['next_value']);unset($row);
    $fails(fn()=>$service->proposeNumbers(1,1,array_replace($values,['offers'=>$values['offers']+['next_value'=>1]])),InvalidArgumentException::class);
    $values['offers']['prefix']='WN';$proposal=$service->proposeNumbers(1,1,$values);$service->save(1,1,'numbering',$panel['version'],$proposal);
    repairAssert(App\Tenancy\TenantNumberService::reserve($pdo,1,'offers')==='WN'.date('y').'-00004','Prefix change reset counter');
    $fails(fn()=>$service->save(1,1,'numbering',$panel['version'],$proposal),App\Tenancy\PermissionConflict::class);

    // Concurrent independent processes reserve against the same locked range.
    $worker='require '.var_export(dirname(__DIR__).'/app/Tenancy/TenantNumberService.php',true).';'
        .'$p=new PDO($argv[1],$argv[2],"",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);'
        .'if(!preg_match("/^weconnect_operations_test_[a-f0-9]{12}$/D",$argv[3]))exit(2);'
        .'$p->exec("USE `".$argv[3]."`");$n=[];for($i=0;$i<10;$i++)$n[]=App\\Tenancy\\TenantNumberService::reserve($p,1,"offers");echo json_encode($n);';
    $workers=[];
    for($i=0;$i<3;$i++){
        $proc=proc_open([PHP_BINARY,'-r',$worker,'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,$database],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        repairAssert(is_resource($proc),'Could not start reservation worker');fclose($pipes[0]);$workers[]=[$proc,$pipes];
    }
    $numbers=[];
    foreach($workers as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);repairAssert(proc_close($proc)===0,'Reservation worker failed: '.$err);$numbers=array_merge($numbers,json_decode($out,true,512,JSON_THROW_ON_ERROR));}
    repairAssert(count($numbers)===30&&count(array_unique($numbers))===30,'Concurrent duplicate reservations');
    $panel2=$service->load(1,2,'numbering');$duplicate=$panel2['values'];foreach($duplicate as &$row)unset($row['next_value']);unset($row);$duplicate['offers']['prefix']='WN';
    $fails(fn()=>$service->save(1,2,'numbering',$panel2['version'],$service->proposeNumbers(1,2,$duplicate)),InvalidArgumentException::class);
    repairAssert($service->load(1,2,'numbering')['values']['offers']['prefix']==='GM-AN','Duplicate prefix was partially saved');
    $pdo->exec("CREATE TRIGGER operation_audit_failure BEFORE INSERT ON tenant_operation_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $before=$service->load(1,1,'mail');$fails(fn()=>$service->save(1,1,'mail',$before['version'],$service->proposeMail(1,1,array_replace($mail,['from_name'=>'Rollback']))),PDOException::class);
    repairAssert($service->load(1,1,'mail')['values']===$before['values'],'Audit rollback failed');$pdo->exec('DROP TRIGGER operation_audit_failure');
    $pending=$service->proposeCopy(1,2);$pdo->exec("DELETE FROM tenant_operation_permissions WHERE user_id=1 AND tenant_id=1 AND area='mail'");
    $fails(fn()=>$service->save(1,2,'mail','1',$pending),DomainException::class);
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=2');$fails(fn()=>App\Tenancy\TenantNumberService::reserve($pdo,2,'offers'),RuntimeException::class);
    echo "Tenant operations: mail copy/credential isolation, permissions/revocation, audit rollback, local send block, separate counters, collision checks, prefix conflict and transaction rollback passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
