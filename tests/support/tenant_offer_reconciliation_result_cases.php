<?php
$resultReader=new App\Tenancy\TenantOfferMailResult($pdo);
$attempt=$pdo->query("SELECT * FROM tenant_offer_deliveries WHERE tenant_id=$w AND offer_id=1 AND reconciliation='confirmed_sent' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
repairAssert((bool)$attempt,'Missing real synthetic clarification fixture');$resultId=(int)$attempt['id'];
$readResult=static fn(int $actor=1,int $tenant=0,int $offer=1,int $delivery=0):array=>$resultReader->reconciliation($actor,$tenant?:$w,$offer,$delivery?:$resultId);
$resultBefore=$databaseState();$transportBefore=$dispatchCount();$feedback=$readResult();
$url=$resultReader->redirect((int)$attempt['actor_id'],$w,1,$attempt['request_key']);parse_str(parse_url($url,PHP_URL_QUERY),$senderFeedback);unset($senderFeedback['id'],$senderFeedback['tenant']);$senderFeedback=array_map('intval',$senderFeedback);
repairAssert($feedback===['result'=>'sent','feedback'=>$senderFeedback],'Sender/reviewer feedback drift');
repairAssert(isset($feedback['feedback']['mail_sent'],$feedback['feedback']['pdf_archive_error'],$feedback['feedback']['mail_followup_error'])&&!isset($feedback['feedback']['pdf_archived'],$feedback['feedback']['mail_error']),'Confirmed clarification lost archive/followup warning');
$readResult();repairAssert($resultBefore===$databaseState()&&$transportBefore===$dispatchCount(),'Result read caused writes or transport');
$rejectResult=static function(Closure $call):void{try{$call();}catch(DomainException|App\Tenancy\PermissionConflict|InvalidArgumentException){return;}throw new RuntimeException('Expected result denial');};
foreach([fn()=>$readResult(1,$g),fn()=>$readResult(1,$w,4),fn()=>$readResult(1,$w,1,999999),fn()=>$resultReader->reconciliation(1,$w,1,0)]as$call)$rejectResult($call);
$pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=? AND scope_code='offers.delivery.reconcile'")->execute([$w]);
try{$rejectResult(fn()=>$readResult());}finally{$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(1,?,'offers.delivery.reconcile',3)")->execute([$w]);}
// A different active Sysadmin reads the original sender's outcomes even after the sender account is locked.
$hadRole=(bool)$pdo->query('SELECT 1 FROM user_roles WHERE user_id=3 AND role_id=90')->fetchColumn();
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(3,90)');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
try{
 repairAssert($readResult(3)===$feedback,'Reviewer incorrectly inherits original sender account status or copy ownership');
 $rejectResult(fn()=>$readResult());
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$rejectResult(fn()=>$readResult(3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');$rejectResult(fn()=>$readResult(3));
}finally{$pdo->exec("UPDATE users SET status='active' WHERE id IN(1,3)");if($hadRole)$pdo->exec('INSERT IGNORE INTO user_roles VALUES(3,90)');else $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');}
// Malformed or absent clarification cannot be disguised as a confirmed result.
try{
 $pdo->exec("UPDATE tenant_offer_deliveries SET reconciliation=NULL WHERE id=$resultId");$rejectResult(fn()=>$readResult());
 $pdo->exec("UPDATE tenant_offer_deliveries SET reconciliation='confirmed_failed' WHERE id=$resultId");$rejectResult(fn()=>$readResult());
 $pdo->exec("UPDATE tenant_offer_deliveries SET status='failed' WHERE id=$resultId");repairAssert($readResult()===['result'=>'failed','feedback'=>['mail_error'=>1]],'Failed clarification claims sent/archive followups');
}finally{$pdo->prepare('UPDATE tenant_offer_deliveries SET status=?,reconciliation=? WHERE id=?')->execute([$attempt['status'],$attempt['reconciliation'],$resultId]);}
$proofKey=substr(hash('sha256','pdf.send.prepared:'.$attempt['request_key']),0,32);
$proofQuery=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=1 AND action_code='pdf.send.prepared' AND request_key=?");$proofQuery->execute([$w,$proofKey]);$proof=$proofQuery->fetchColumn();
$proofWrite=$pdo->prepare("UPDATE tenant_offer_workflow_audit SET after_values=? WHERE tenant_id=? AND offer_id=1 AND action_code='pdf.send.prepared' AND request_key=?");
try{$proofWrite->execute(['{}',$w,$proofKey]);repairAssert($readResult()===['result'=>'sent','feedback'=>[]],'Historical unmarked attempt reinterpreted');}finally{$proofWrite->execute([$proof,$w,$proofKey]);}
$pdo->beginTransaction();try{try{$readResult();throw new RuntimeException('Caller transaction accepted');}catch(LogicException){}}finally{$pdo->rollBack();}
repairAssert($resultBefore===$databaseState()&&$transportBefore===$dispatchCount(),'Result tests left changed state');
echo "Clarification result: persisted sender/reviewer parity, confirmed transport with failed archive, no writes/replay/transport, tenant/offer/attempt boundaries, review grant/account/role revocation, Sysadmin and inactive original sender passed.\n";
