<?php
$customerRounds=new App\Tenancy\TenantTenderCustomerRound($pdo);
$legacyTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$pdo->exec("UPDATE tenders SET status_code='approval' WHERE id=$legacyTender");
$summary=(new App\Tenancy\TenantTenderWorkflow($pdo,$root))->summary(1,$w,$legacyTender);
repairAssert($summary['legacy']&&$summary['approval']==='Keine Freigaberunde vorhanden','Legacy status falsely presented as approval');
$legacyVersion=$approval->version(1,$w,$legacyTender);$legacyKey=bin2hex(random_bytes(16));
$blocked(fn()=>$reopen->reopen(1,$g,$legacyTender,0,$legacyVersion,$legacyKey,'Altstatus klären'),'Cross-tenant legacy reopen');
$reopen->reopen(1,$w,$legacyTender,0,$legacyVersion,$legacyKey,'Altstatus klären');
$reopen->reopen(1,$w,$legacyTender,0,$legacyVersion,$legacyKey,'Altstatus klären');
repairAssert($service->find(1,$w,$legacyTender)['status_code']==='draft'&&$approval->current(1,$w,$legacyTender)===null,'Legacy reopening manufactured an approval');
$service->save(1,$w,$legacyTender,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$legacyTender)),bin2hex(random_bytes(16)),$data);
$docs->store(1,$w,$legacyTender,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$legacyTender)),bin2hex(random_bytes(16)),'pending.txt','final','Synthetic pending approval');
$pendingRound=$approval->request(1,$w,$legacyTender,$approval->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'all',[1,2]);
$oldDecisions=$pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$pendingRound)->fetchAll();
$blocked(fn()=>$reopen->reopen(1,$w,$legacyTender,0,$approval->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'Wrong legacy form'),'Real approval bypassed as legacy');
$reopen->reopen(1,$w,$legacyTender,$pendingRound,$approval->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'Preise überarbeiten');
repairAssert($approval->current(1,$w,$legacyTender)['status']==='withdrawn','Pending round not withdrawn');
repairAssert($oldDecisions===$pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$pendingRound)->fetchAll(),'Pending decision evidence overwritten');
$newApproval=$approval->request(1,$w,$legacyTender,$approval->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'any',[1]);
$blocked(fn()=>$approval->decide(1,$w,$legacyTender,$pendingRound,$approval->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'approved','Old decision'),'Withdrawn pending decision revived');
$inbox=(new App\Tenancy\TenantTenderApprovalInbox($pdo))->page(1,$w);
repairAssert(!in_array($pendingRound,array_column($inbox['rows'],'id')),'Withdrawn round remains in inbox');
$sourceBefore=$pdo->query('SELECT * FROM tenders WHERE id='.$legacyTender)->fetch();
$sourceApproval=$approval->current(1,$w,$legacyTender);
$expected=$customerRounds->version(1,$w,$legacyTender);$key=bin2hex(random_bytes(16));
$args=[$legacyTender,$expected,$key,'Kundenrunde mit langen Bezeichnungen','2026-11-10T14:30','Weitere Kundenverhandlung'];
$blocked(fn()=>$customerRounds->create(1,$g,...$args),'Cross-tenant customer round created');
$blocked(fn()=>$customerRounds->create(3,$w,...$args),'Unprivileged customer round created');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
foreach(['locked','revoked'] as $state){
 if($state==='locked')$pdo->exec("UPDATE users SET status='locked' WHERE id=99");else $pdo->exec('DELETE FROM user_roles WHERE user_id=99');
 $blocked(fn()=>$customerRounds->create(99,$w,...$args),$state.' sysadmin created customer round');
 if($state==='locked')$pdo->exec("UPDATE users SET status='active' WHERE id=99");else $pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
}
$blocked(fn()=>$customerRounds->create(99,$w,$legacyTender,str_repeat('0',64),$key,'Round','2026-11-10T14:30','Reason'),'Stale customer round created');
try{$customerRounds->create(99,$w,$legacyTender,$expected,$key,'Round','2026-02-30T14:30','Reason');throw new RuntimeException('Invalid date accepted');}catch(InvalidArgumentException){}
$beforeCount=(int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn();
$pdo->exec("CREATE TRIGGER fail_new_customer_round BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic customer round failure'");
try{$customerRounds->create(99,$w,...$args);throw new RuntimeException('Missing rollback');}catch(PDOException){}
$pdo->exec('DROP TRIGGER fail_new_customer_round');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===$beforeCount,'New round left orphan tender');
$next=$customerRounds->create(99,$w,...$args);
repairAssert($customerRounds->create(99,$w,...$args)===$next,'Customer round replay duplicated tender');
$blocked(fn()=>$customerRounds->create(99,$w,$legacyTender,$expected,$key,'Changed title','2026-11-10T14:30','Weitere Kundenverhandlung'),'Changed replay accepted');
$nextRow=$service->find(99,$w,$next);
$blocked(fn()=>$service->save(99,$w,$next,2,App\Tenancy\TenantTenderWorkspace::version($nextRow),bin2hex(random_bytes(16)),$data),'Related customer round moved to another company');
repairAssert($nextRow['status_code']==='draft'&&$nextRow['submission_deadline']==='2026-11-10 14:30:00'&&(int)$nextRow['customer_id']===1,'New round fields wrong');
repairAssert($sourceBefore===$pdo->query('SELECT * FROM tenders WHERE id='.$legacyTender)->fetch()&&$sourceApproval===$approval->current(1,$w,$legacyTender),'New customer round altered source');
repairAssert($approval->current(99,$w,$next)===null&&$docs->listing(99,$w,$next)===[],'New round inherited approval or documents');
$series=$customerRounds->series(99,$w,$next);
repairAssert(array_column($series['rows'],'number')===[1,2]&&$series['root_id']===$legacyTender&&$series['latest_id']===$next,'Round relationship lost');
$blocked(fn()=>$customerRounds->create(1,$w,$legacyTender,$customerRounds->version(1,$w,$legacyTender),bin2hex(random_bytes(16)),'Duplicate branch','2026-12-10T14:30','Wrong branch'),'Older round created competing successor');
$service->save(99,$w,$next,1,App\Tenancy\TenantTenderWorkspace::version($nextRow),bin2hex(random_bytes(16)),$data);
$third=$customerRounds->create(1,$w,$next,$customerRounds->version(1,$w,$next),bin2hex(random_bytes(16)),'Third round','2026-12-10T14:30','Third customer request');
repairAssert(array_column($customerRounds->series(1,$w,$third)['rows'],'number')===[1,2,3],'Third round chain broken');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
echo "Customer rounds: legacy and pending reopen, unchanged evidence, old decision rejection, distinct draft/deadline/documents/approval, linked history, replay, rollback, stale versions, tenant and sysadmin boundaries passed.\n";

require __DIR__.'/tenant_tender_round_reason_cases.php';
