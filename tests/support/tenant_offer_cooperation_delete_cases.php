<?php
declare(strict_types=1);

$schema=App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/183_cooperation_agreements.sql'));
$pdo->exec($schema[0]);
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),message TEXT,new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.cooperation.delete',1)");
$insert=$pdo->prepare('INSERT INTO cooperation_agreements(agreement_number,offer_id,original_offer_number,customer_signatory_name,wenzel_signatory_name,created_at,updated_at) VALUES(?,?,?,"Customer","Internal",NOW(),NOW())');
foreach([[1,'KV-OWN-1'],[2,'KV-OWN-2'],[3,'KV-OTHER'],[4,'KV-FOREIGN'],[6,'KV-HIDDEN']] as [$offer,$number])$insert->execute([$number,$offer,'ORIGINAL-'.$offer]);
$ids=$pdo->query('SELECT agreement_number,id FROM cooperation_agreements')->fetchAll(PDO::FETCH_KEY_PAIR);
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try {
 $service=new App\Tenancy\TenantOfferCooperationDelete($pdo);
 $delete=static fn(int $id=0,string $number='',int $actor=1,?int $tenant=null)=>$service->delete($actor,$tenant??$w,$id,$number,'192.0.2.1','Synthetic');
 $state=static fn()=>serialize([$pdo->query('SELECT * FROM cooperation_agreements ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()]);
 $reject=static function(callable $call,string $type=DomainException::class)use($state):void{$before=$state();try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof $type,'Unexpected cooperation denial '.get_class($error).': '.$error->getMessage());}repairAssert($before===$state(),'Denied cooperation deletion changed row or audit');};
 $first=$delete((int)$ids['KV-OWN-1']);
 repairAssert($first['agreement_number']==='KV-OWN-1' && (int)$first['offer_id']===1 && $first['offer_number']==='OWN-CREATOR','Deleted agreement result differs from old route');
 $audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();$data=json_decode((string)$audit['new_data'],true);
 repairAssert($audit['event_type']==='offer.cooperation.deleted' && $audit['entity_type']==='offer' && $audit['entity_id']==='1' && (int)$audit['user_id']===1 && $data['agreement_number']==='KV-OWN-1' && $data['offer_number']==='OWN-CREATOR' && (int)$data['tenant_id']===$w,'Legacy delete audit contract changed');
 $second=$delete(0,'  KV-OWN-2  ');repairAssert($second['agreement_number']==='KV-OWN-2','Agreement-number fallback changed');
 $reject(fn()=>$delete((int)$ids['KV-OWN-1']));
 $reject(fn()=>$delete((int)$ids['KV-OTHER']));$reject(fn()=>$delete((int)$ids['KV-FOREIGN']));$reject(fn()=>$delete((int)$ids['KV-HIDDEN']));
 $reject(fn()=>$delete((int)$ids['KV-FOREIGN'],'',1,$g));
 $reject(fn()=>$delete(0,'KV-FOREIGN'));
 $reject(fn()=>$delete(0,'',1),InvalidArgumentException::class);
 $insert->execute(['KV-REVOKE',1,'ORIGINAL-1']);$revokeId=(int)$pdo->lastInsertId();
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.cooperation.delete',0)");$reject(fn()=>$delete($revokeId));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$delete($revokeId));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$reject(fn()=>$delete($revokeId));$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$delete($revokeId));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$delete($revokeId));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("CREATE TRIGGER cooperation_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 $reject(fn()=>$delete($revokeId),PDOException::class);$pdo->exec('DROP TRIGGER cooperation_audit_failure');
 repairAssert((int)$pdo->query('SELECT COUNT(*) FROM cooperation_agreements WHERE id='.$revokeId)->fetchColumn()===1,'Audit failure did not roll back deletion');
 // A positive ID wins over a mismatching number, as in CooperationAgreementService::delete.
 $result=$delete($revokeId,'KV-FOREIGN');repairAssert($result['agreement_number']==='KV-REVOKE' && (int)$pdo->query("SELECT COUNT(*) FROM cooperation_agreements WHERE agreement_number='KV-FOREIGN'")->fetchColumn()===1,'Legacy ID precedence changed');
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $sys=$delete((int)$ids['KV-OTHER'],'',3,$w);repairAssert($sys['agreement_number']==='KV-OTHER','Sysadmin without membership denied');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$delete((int)$ids['KV-FOREIGN'],'',3,$g));$pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Cooperation delete left transaction open');
 echo "Offer cooperation delete: ID/number precedence, exact row/event, tenant/object/live rights, Sysadmin and atomic audit rollback passed.\n";
} finally {
 foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
 $pdo->exec('DROP TABLE audit_logs');$pdo->exec('DROP TABLE cooperation_agreements');
}
