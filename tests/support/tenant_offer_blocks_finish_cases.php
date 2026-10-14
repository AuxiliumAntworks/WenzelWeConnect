<?php
declare(strict_types=1);
// Synthetic fixture alongside the current handler's exact UPDATE semantics.
$pdo->exec('ALTER TABLE offer_block_instances ADD edit_status VARCHAR(20) NULL, ADD updated_by INT NULL, ADD updated_at DATETIME NULL');
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),message TEXT,new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO offer_block_instances(id,offer_id,title,is_enabled,edit_status) VALUES
 (9001,1,'Open',1,'open'),(9002,1,'Done',1,'complete'),(9003,1,'Disabled',0,'open'),(9004,1,'Null open',1,NULL),
 (9011,2,'Reference open',1,'open'),(9012,2,'Reference done',1,'complete'),(9013,2,'Reference disabled',0,'open'),(9014,2,'Reference null',1,NULL),
 (9031,3,'Other offer',1,'open'),(9041,4,'Foreign tenant',1,'open'),(9061,6,'Hidden offer',1,'open')");
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try{
 $service=new App\Tenancy\TenantOfferBlocksFinish($pdo);
 $finish=static fn(int $id=1,int $actor=1,?int $tenant=null)=>$service->finish($actor,$tenant??$w,$id,'192.0.2.1','Synthetic Browser');
 $state=static fn()=>serialize([$pdo->query('SELECT id,offer_id,is_enabled,edit_status,updated_by,updated_at FROM offer_block_instances ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()]);
 $reject=static function(callable $call,string $expected=DomainException::class)use($state):void{$before=$state();try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof $expected,'Unexpected finish denial '.get_class($error).': '.$error->getMessage());}repairAssert($before===$state(),'Denied finish mutated blocks or audit');};
 $result=$finish();repairAssert($result===['status'=>'saved','changed'=>2],'Active/open count changed');
 // The current handler's statement is the comparison reference on an equivalent offer.
 $old=$pdo->prepare('UPDATE offer_block_instances SET edit_status="complete",updated_by=:updated_by,updated_at=NOW() WHERE offer_id=:offer_id AND is_enabled=1 AND COALESCE(edit_status,"open")<>"complete"');
 $old->execute([':updated_by'=>1,':offer_id'=>2]);repairAssert($old->rowCount()===2,'Legacy reference count changed');
 $one=$pdo->query('SELECT id,edit_status,updated_by FROM offer_block_instances WHERE offer_id=1 ORDER BY id')->fetchAll();
 $two=$pdo->query('SELECT id,edit_status,updated_by FROM offer_block_instances WHERE offer_id=2 ORDER BY id')->fetchAll();
 repairAssert(array_map(fn($r)=>[$r['edit_status'],$r['updated_by']],$one)===array_map(fn($r)=>[$r['edit_status'],$r['updated_by']],$two),'Legacy row outcomes differ');
 repairAssert($finish()===['status'=>'saved','changed'=>0],'Repeated finish did not preserve no-op result');
 $events=$pdo->query('SELECT user_id,event_type,entity_id,new_data FROM audit_logs ORDER BY id')->fetchAll();
 repairAssert(count($events)===2 && array_map(fn($e)=>(int)(json_decode($e['new_data'],true)['changed']??-1),$events)===[2,0]
  && $events[0]['event_type']==='offer.blocks.finished_all' && (int)$events[0]['user_id']===1 && $events[0]['entity_id']==='1','Legacy event or no-op audit changed');
 foreach([3,4,5,6]as$id)$reject(fn()=>$finish($id));$reject(fn()=>$finish(1,1,$g));
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',0)");$reject($finish);$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject($finish);$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$reject($finish);$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject($finish);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject($finish);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("UPDATE offers SET status='sent' WHERE id=1");repairAssert($finish()===['status'=>'locked','changed'=>0],'Sent offer was not locked');$pdo->exec("UPDATE offers SET status='draft' WHERE id=1");
 // The current handler uses only the status/delivery lock; approval_status alone is not a new condition.
 $pdo->exec("UPDATE offers SET approval_status='requested' WHERE id=1");repairAssert($finish()===['status'=>'saved','changed'=>0],'Draft offer acquired a stricter approval condition');$pdo->exec("UPDATE offers SET approval_status=NULL WHERE id=1");
 $pdo->exec("UPDATE offer_block_instances SET edit_status='open' WHERE id=9001");
 $pdo->exec("CREATE TRIGGER finish_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit failure'");
 $reject($finish,PDOException::class);$pdo->exec('DROP TRIGGER finish_audit_failure');
 repairAssert($pdo->query('SELECT edit_status FROM offer_block_instances WHERE id=9001')->fetchColumn()==='open','Audit failure did not roll back block');
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 repairAssert($finish(3,3,$w)===['status'=>'saved','changed'=>1],'Sysadmin without membership denied');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$finish(3,3,$w));$pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Finish left transaction open');
 $pdo->exec('DELETE FROM offer_block_instances WHERE id>=9000');$pdo->exec('DROP TABLE audit_logs');
 $pdo->exec('ALTER TABLE offer_block_instances DROP COLUMN edit_status,DROP COLUMN updated_by,DROP COLUMN updated_at');
 echo "Offer blocks finish: exact legacy row/count/no-op parity, tenant/object, live rights, status lock, Sysadmin and atomic audit rollback passed.\n";
}finally{foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}}
