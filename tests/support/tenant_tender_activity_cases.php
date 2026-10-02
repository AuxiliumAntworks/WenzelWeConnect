<?php
// Re-read evidence produced by the complete synthetic process suite, including replay/rollback cases.
$activityReader=new App\Tenancy\TenantTenderActivity($pdo);
$allActivity=[];
foreach($pdo->query('SELECT id FROM tenders WHERE tenant_id='.(int)$w.' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $activityTender){
    $events=$activityReader->listing(1,$w,(int)$activityTender);
    repairAssert($events===$activityReader->listing(1,$w,(int)$activityTender),'Activity reads changed evidence/order');
    foreach($events as $event){repairAssert(array_keys($event)===['event_type','message','created_at','user_name'],'Private activity metadata exposed');$allActivity[]=$event;}
}
$activityTypes=array_count_values(array_column($allActivity,'event_type'));
foreach(['tender.create','tender.edit','documents.uploaded','document.uploaded','document.removed','price_request.created','price_request.edit','price_request.activate','price_request.cancel','price_request.withdraw','price_request.reply','price_request.accept_result','approval.requested','approval.approved','approval.rejected','tender.no_review','submission.recorded','submission.withdrawn','tender.reopen','result.recorded','result.withdrawn','tender.new_round','status','archive.created','delivery.started','delivery.sent','delivery.reconciled','customer_link.created','customer_link.revoked'] as $type)repairAssert(($activityTypes[$type]??0)>0,'Actual workflow evidence missing: '.$type);
foreach(['tenant_tender_approvals'=>'approval.requested','tenant_tender_submissions'=>'submission.recorded','tenant_tender_submission_withdrawals'=>'submission.withdrawn','tenant_tender_result_withdrawals'=>'result.withdrawn','tenant_tender_request_writes'=>'price_request.created'] as $table=>$type){
    $count=(int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE tenant_id='.(int)$w.($table==='tenant_tender_approvals'?" AND mode<>'none'":''))->fetchColumn();
    repairAssert($activityTypes[$type]===$count,'Missing or duplicated durable events: '.$type);
}
$batchEvents=$activityReader->listing(1,$w,$batchTender);
repairAssert(count(array_filter($batchEvents,static fn(array $e):bool=>$e['event_type']==='documents.uploaded'))===2,'Batch retries duplicated activity');
repairAssert(!array_filter($batchEvents,static fn(array $e):bool=>$e['event_type']==='document.uploaded'),'Batch uploads duplicated individual evidence');
$blocked(fn()=>$activityReader->listing(1,$g,$batchTender),'Cross-tenant activity exposed');
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
repairAssert(count($activityReader->listing(99,$w,$batchTender))===count($batchEvents),'Sysadmin without memberships/grants lost activity');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$activityReader->listing(99,$w,$batchTender),'Locked sysadmin read activity');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$activityReader->listing(99,$w,$batchTender),'Revoked sysadmin read activity');
echo "Tender activity: complete real process evidence, historical withdrawals, exact event counts, batch replay, cross-tenant isolation and live sysadmin/account revocation passed.\n";
