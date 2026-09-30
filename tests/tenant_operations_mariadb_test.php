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
    require __DIR__.'/support/tenant_administration_global_roles.php';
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
    // Sysadmins administer numbering without persistent grants or memberships.
    $pdo->exec("INSERT INTO users VALUES(4,'active'),(5,'active'),(6,'locked'),(7,'disabled'),(8,'active'),(9,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'legacy','SYSADMIN'),(3,'superadmin','Superadmin'),(4,'admin','Admin')");
    $pdo->exec('INSERT INTO user_roles VALUES(4,1),(5,2),(6,1),(7,1),(8,3),(9,4)');
    foreach([4,5] as $actor) {
        $contexts=$service->contexts($actor,'numbering');
        repairAssert(array_map('intval',array_column($contexts,'id'))===[1,2,3],'Sysadmin has no numbering contexts without a grant');
        repairAssert(array_map('intval',array_column($contexts,'can_write'))===[1,1,1],'Sysadmin numbering is not writable');
        $service->authorize($actor,1,'numbering',true);
        $fails(fn()=>$service->authorize($actor,99999,'numbering',true),DomainException::class);
        repairAssert(count($service->contexts($actor,'mail'))===3,'Sysadmin mail contexts missing');
        $service->authorize($actor,1,'mail',true);
        $fails(fn()=>$service->authorize($actor,1,'unknown'),InvalidArgumentException::class);
    }
    foreach([2,6,7,8,9] as $actor) {
        repairAssert($service->contexts($actor,'numbering')===[],'Unauthorized actor has numbering contexts');
        $fails(fn()=>$service->load($actor,1,'numbering'),DomainException::class);
    }
    $pdo->exec("INSERT INTO tenant_operation_permissions VALUES(2,1,'numbering',0),(6,1,'numbering',1)");
    $service->load(2,1,'numbering');
    $fails(fn()=>$service->authorize(2,1,'numbering',true),DomainException::class);
    $fails(fn()=>$service->authorize(6,1,'numbering',true),DomainException::class);
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=2');
    $before=$service->load(4,2,'numbering');$values=$before['values'];
    foreach($values as &$row)unset($row['next_value']);unset($row);
    $values['offers']['format']='{prefix}{yyyy}-{number:5}';
    $draft=$service->proposeNumbers(4,2,$values);
    $service->save(4,2,'numbering',$before['version'],$draft);
    $after=$service->load(4,2,'numbering');
    repairAssert($after['values']['offers']['format']===$values['offers']['format'],'Sysadmin change not saved');
    repairAssert(array_column($after['values'],'next_value')===array_column($before['values'],'next_value'),'Sysadmin changed counters');
    repairAssert((int)$pdo->query('SELECT actor_id FROM tenant_operation_audit ORDER BY id DESC LIMIT 1')->fetchColumn()===4,'Sysadmin audit missing');
    repairAssert((int)$pdo->query('SELECT access_enabled FROM app_tenants WHERE id=2')->fetchColumn()===0,'Administration enabled tenant');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id IN(4,5)')->fetchColumn()===0,'Administration created memberships');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_operation_permissions WHERE user_id IN(4,5)')->fetchColumn()===0,'Administration created permanent grants');
    $fails(fn()=>$service->save(4,2,'numbering',$before['version'],$draft),App\Tenancy\PermissionConflict::class);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    repairAssert($service->contexts(4,'numbering')===[],'Revoked Sysadmin retained numbering contexts');
    $fails(fn()=>$service->save(4,2,'numbering',$after['version'],$draft),DomainException::class);
    repairAssert(!$pdo->inTransaction(),'Denied save retained transaction');
    repairAssert($service->load(5,2,'numbering')['values']===$after['values'],'Denied save changed settings');
    $values['offers']['format']=$before['values']['offers']['format'];
    $service->save(5,2,'numbering',$after['version'],$service->proposeNumbers(5,2,$values));
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=2');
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
    // The global rule also applies to mail writes/copies, without a separate mail grant.
    $mailPanel=$service->load(5,1,'mail');
    $mailDraft=$service->proposeMail(5,1,array_replace($mailPanel['values'],['from_name'=>'Global Sysadmin']));
    $service->save(5,1,'mail',$mailPanel['version'],$mailDraft);
    repairAssert($service->load(5,1,'mail')['values']['from_name']==='Global Sysadmin','Sysadmin mail write denied');
    repairAssert($service->load(5,2,'mail')['canCopy'],'Sysadmin source copy denied');
    $mailTarget=$service->load(5,2,'mail');$mailCopy=$service->proposeCopy(5,2);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=5');
    $fails(fn()=>$service->save(5,2,'mail',$mailTarget['version'],$mailCopy),DomainException::class);
    repairAssert(!$pdo->inTransaction(),'Revoked Sysadmin mail save retained transaction');
    echo "Tenant operations: mail copy/credential isolation, permissions/revocation, audit rollback, local send block, separate counters, collision checks, prefix conflict and transaction rollback passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
