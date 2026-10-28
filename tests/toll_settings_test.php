<?php
declare(strict_types=1);
require __DIR__.'/support/toll_fixture.php';
use App\Services\Toll\{TenantTollSettings,InternalCorrection};
use App\Tenancy\{PermissionConflict,PermissionFormContext};
use App\Http\Controller\TollSettingsController;
$checks=0;
function check(bool $ok,string $message):void{global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
function rejects(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){check($e instanceof $class,'Wrong error: '.$e->getMessage());return;}check(false,'Expected '.$class);}
$pdo=tollTestConnection();$db=tollTestFixture($pdo);
try{
 $service=new TenantTollSettings($pdo);check($service->ready(),'Schema ready');
 check($service->load(1)['nl_correction_cents']===1250&&$service->load(2)['revision']===0,'Independent initial values');
 check(count($service->contexts(1))===1&&count($service->contexts(3))===3,'Member and Sysadmin contexts');
 check(count($service->contexts(7))===0,'Unassigned editor has no tenant');
 rejects(fn()=>$service->authorize(1,2),DomainException::class);
 rejects(fn()=>$service->authorize(4,1),DomainException::class);
 rejects(fn()=>$service->save(5,1,0,'12.50'),DomainException::class);
 rejects(fn()=>$service->save(6,2,0,'12.50'),DomainException::class);
 $service->save(1,1,0,'20,50');$service->save(2,2,0,'0');
 check($service->load(1)['nl_correction_cents']===2050&&$service->load(2)['nl_correction_cents']===0,'Save, reload and zero stay tenant-specific');
 rejects(fn()=>$service->save(1,1,0,'99'),PermissionConflict::class);
 tollTestMigration($pdo);check($service->load(1)['nl_correction_cents']===2050,'Repeated migration preserves saved setting');
 foreach(['','-1','1e2','1.005','1,234.56','1.2.3',[],null,'1000000000.00'] as $bad)rejects(fn()=>$service->save(1,1,1,$bad),InvalidArgumentException::class);
 foreach(['12,50'=>1250,'12.5'=>1250,'0'=>0,' 12.50 '=>1250,'999999999.99'=>99999999999] as $raw=>$expected)check(InternalCorrection::parseEuro((string)$raw)===$expected,'Decimal cents '.$raw);
 $pdo->exec("CREATE TRIGGER fail_toll_audit BEFORE INSERT ON tenant_toll_settings_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 rejects(fn()=>$service->save(1,1,1,'9'),PDOException::class);
 check($service->load(1)['nl_correction_cents']===2050&&$service->load(1)['revision']===1,'Audit failure rolls back values and revision');
 $pdo->exec('DROP TRIGGER fail_toll_audit');
 $service->save(3,3,0,'12.50');check($service->load(3)['nl_correction_cents']===1250,'Sysadmin without grant/membership can administer inactive tenant');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');rejects(fn()=>$service->save(3,3,1,'1'),DomainException::class);
 $pdo->exec('INSERT INTO user_roles VALUES(3,3)');
 rejects(fn()=>$service->authorize(3,1,'settings.view',2),DomainException::class);
 $pdo->exec("UPDATE users SET status='blocked' WHERE id=1");rejects(fn()=>$service->save(1,1,1,'1'),DomainException::class);
 $pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec('DELETE FROM role_permissions WHERE role_id=1 AND permission_id=2');rejects(fn()=>$service->save(1,1,1,'1'),DomainException::class);
 $pdo->exec('INSERT INTO role_permissions VALUES(1,2)');
 $pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=1");rejects(fn()=>$service->save(1,1,1,'1'),DomainException::class);
 $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1");
 $c=InternalCorrection::netherlands(3000,1250);check($c['official_cents']===3000&&$c['internal_correction_cents']===-1250&&$c['internal_total_cents']===1750,'Official amount retained, separate internal adjustment');
 check(InternalCorrection::netherlands(700,1250)['internal_correction_cents']===-700,'Cap to actual NL toll');
 check(InternalCorrection::netherlands(0,1250)['internal_total_cents']===0,'No NL toll means no deduction');
 check(InternalCorrection::netherlands(3000,0)['internal_total_cents']===3000,'Zero disables correction');
 rejects(fn()=>InternalCorrection::netherlands(-1,1250),InvalidArgumentException::class);
 $context=['actor'=>1,'tenant'=>1,'type'=>'toll_settings','workspace'=>'test-workspace','expected'=>1];$fields=PermissionFormContext::sign($context,'test-key');
 $verified=PermissionFormContext::verify($fields['context'],$fields['signature'],'test-key',1);TollSettingsController::verifyContext($verified,1,'test-workspace');
 rejects(fn()=>TollSettingsController::verifyContext($verified,2,'test-workspace'),PermissionConflict::class);
 rejects(fn()=>TollSettingsController::verifyContext($verified,1,'changed'),PermissionConflict::class);
 rejects(fn()=>PermissionFormContext::verify($fields['context'].'x',$fields['signature'],'test-key',1),DomainException::class);
 rejects(fn()=>PermissionFormContext::verify($fields['context'],$fields['signature'],'test-key',2),DomainException::class);
 $logs=$pdo->query('SELECT tenant_id,actor_id,before_values,after_values FROM tenant_toll_settings_audit ORDER BY id')->fetchAll();
 check(count($logs)===3&&(int)$logs[2]['actor_id']===3&&(int)$logs[2]['tenant_id']===3,'Atomic audit with actual Sysadmin actor');
 echo "OK: $checks checks — tenant isolation, permissions/revocation, persistence, conflicts, atomic audit, signed context and separate correction.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
