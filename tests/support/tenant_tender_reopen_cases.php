<?php
$reopen=new App\Tenancy\TenantTenderReopen($pdo,$root);
[$reopenTender,$reopenRound]=$createApprovedTender('reopen');
$reopenExpected=$approval->version(1,$w,$reopenTender);$reopenKey=bin2hex(random_bytes(16));
$reopenLink=$publicLinks->create(1,$w,$reopenTender,$reopenRound,$reopenExpected,bin2hex(random_bytes(16)),1,14);
$beforeDecisions=$pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$reopenRound)->fetchAll();
$beforeApproval=$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$reopenRound)->fetch();
repairAssert($reopen->allowed(1,$w,$reopenTender),'Ordinary writer with approval right denied');
$blocked(fn()=>$reopen->reopen(1,$g,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction'),'Cross-tenant reopen accepted');
$blocked(fn()=>$reopen->reopen(1,$w,$reopenTender,$reopenRound,str_repeat('0',64),$reopenKey,'Correction'),'Stale reopen accepted');
try{$reopen->reopen(1,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'');throw new RuntimeException('Empty reopen reason accepted');}catch(InvalidArgumentException){}
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.approval',0)");
repairAssert($reopen->allowed(1,$w,$reopenTender),'Writer cannot override by reopening');
// Overriding is a writer decision; reviewer approval rights are not granted by it.
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
repairAssert(!$reopen->allowed(1,$w,$reopenTender),'Reader can reopen');
$blocked(fn()=>$reopen->reopen(1,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction'),'Reader allowed reopen');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders'");
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.approval'");
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
repairAssert($reopen->allowed(99,$w,$reopenTender),'Non-member global sysadmin denied reopen');
foreach(['locked','revoked'] as $state){
 if($state==='locked')$pdo->exec("UPDATE users SET status='locked' WHERE id=99");else $pdo->exec('DELETE FROM user_roles WHERE user_id=99');
 repairAssert(!$reopen->allowed(99,$w,$reopenTender),$state.' sysadmin can see reopen');
 $blocked(fn()=>$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction'),$state.' sysadmin can reopen');
 if($state==='locked')$pdo->exec("UPDATE users SET status='active' WHERE id=99");else $pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
}
$pdo->exec("INSERT INTO tenant_tender_deliveries(tenant_id,tender_id,approval_id,actor_id,request_key,payload_hash,package_sha256,status,recipient_contact_id,recipient,subject) VALUES($w,$reopenTender,$reopenRound,1,'".bin2hex(random_bytes(16))."','".str_repeat('1',64)."','".str_repeat('2',64)."','uncertain',1,'synthetic@example.invalid','Synthetic unresolved delivery')");
$blocked(fn()=>$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction'),'Uncertain delivery allowed reopen');
$pdo->exec("UPDATE tenant_tender_deliveries SET status='sending' WHERE tender_id=$reopenTender");
$blocked(fn()=>$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction'),'In-flight delivery allowed reopen');
$pdo->exec("UPDATE tenant_tender_deliveries SET status='failed' WHERE tender_id=$reopenTender");
$pdo->exec("CREATE TRIGGER reject_tender_reopen BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reopen failure'");
try{$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction');throw new RuntimeException('Reopen rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_reopen');
repairAssert($service->find(1,$w,$reopenTender)['status_code']==='approval'&&$approval->current(1,$w,$reopenTender)['status']==='approved','Failed reopen changed approval');
repairAssert($publicLinks->publicAccess((int)$reopenLink['id'],$reopenLink['token'],'page','weconnect.wenzel-logistics.com')!==[],'Failed reopen revoked customer link');
$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction');
$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Correction');
$blocked(fn()=>$reopen->reopen(99,$w,$reopenTender,$reopenRound,$reopenExpected,$reopenKey,'Different reason'),'Changed reopen replay accepted');
repairAssert($service->find(1,$w,$reopenTender)['status_code']===$beforeApproval['previous_status'],'Previous editing status not restored');
repairAssert($approval->current(1,$w,$reopenTender)['status']==='withdrawn','Withdrawn approval presented as valid');
repairAssert($pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$reopenRound)->fetchAll()===$beforeDecisions&&$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$reopenRound)->fetch()===$beforeApproval,'Reopen overwrote approval evidence');
$blocked(fn()=>$approval->approvedDownload(1,$w,$reopenTender,$reopenRound),'Reopened package still available as approved');
$blocked(fn()=>$publicLinks->publicAccess((int)$reopenLink['id'],$reopenLink['token'],'download','weconnect.wenzel-logistics.com'),'Reopened customer link still active');
$reopenHistory=(new App\Tenancy\TenantTenderApprovalHistory($pdo,$root))->page(1,$w,$reopenTender);
repairAssert($reopenHistory['rows'][0]['reopened']['reason']==='Correction','Reopen history lost reason');
$service->save(1,$w,$reopenTender,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$reopenTender)),bin2hex(random_bytes(16)),$data);
$nextReopenRound=$approval->request(1,$w,$reopenTender,$approval->version(1,$w,$reopenTender),bin2hex(random_bytes(16)),'any',[1]);
repairAssert($nextReopenRound!==$reopenRound,'New approval reused old round');
$blocked(fn()=>$approval->approvedDownload(1,$w,$reopenTender,$reopenRound),'Old approval revived by new pending round');
$approval->decide(1,$w,$reopenTender,$nextReopenRound,$approval->version(1,$w,$reopenTender),bin2hex(random_bytes(16)),'approved','New review');
repairAssert(str_starts_with($approval->approvedDownload(1,$w,$reopenTender,$nextReopenRound)['bytes'],'PK'),'Fresh approved package denied');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');

// The reported path: completed result -> submitted -> approval -> editable, with archive retained.
[$closedTender,$closedRound]=$createApprovedTender('closed-reopen');
$closedAt=(new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna')))->format('Y-m-d\TH:i');
$closedSubmissionId=(new App\Tenancy\TenantTenderSubmission($pdo,$root))->record(1,$w,$closedTender,$closedRound,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'portal','Synthetic portal','Test receipt','',$closedAt);
$closedResultId=(new App\Tenancy\TenantTenderResult($pdo,$root))->record(1,$w,$closedTender,$closedSubmissionId,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'lost','Test result','Synthetic test','',$closedAt);
(new App\Tenancy\TenantTenderArchive($pdo,$root))->create(1,$w,$closedTender,$closedResultId,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)));
$closedResult=['id'=>$closedResultId];$closedSubmission=['id'=>$closedSubmissionId];
$archiveBefore=$pdo->query('SELECT * FROM tenant_tender_archives WHERE tender_id='.$closedTender)->fetchAll();
$blocked(fn()=>$reopen->reopen(1,$w,$closedTender,$closedRound,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'Correction'),'Closed result bypassed');
$correction->withdrawResult(1,$w,$closedTender,(int)$closedResult['id'],$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'Reopen test');
$blocked(fn()=>$reopen->reopen(1,$w,$closedTender,$closedRound,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'Correction'),'Submission bypassed');
$correction->withdrawSubmission(1,$w,$closedTender,(int)$closedSubmission['id'],$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'Reopen test');
$reopen->reopen(1,$w,$closedTender,$closedRound,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'Reopen test');
repairAssert(!App\Tenancy\TenantTenderWorkspace::workflowLocked($service->find(1,$w,$closedTender)['status_code']),'Full correction cycle remained locked');
repairAssert($pdo->query('SELECT * FROM tenant_tender_archives WHERE tender_id='.$closedTender)->fetchAll()===$archiveBefore,'Reopen altered archive');
echo "Tender reopen: complete correction cycle, immutable evidence/archive, edit and reapproval, link revocation, unresolved delivery, tenant/rights/sysadmin revocation, stale form, rollback and replay passed.\n";
