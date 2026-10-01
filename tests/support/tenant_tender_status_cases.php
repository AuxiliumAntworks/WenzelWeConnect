<?php
$statusService=new App\Tenancy\TenantTenderStatus($pdo);
// Every writer can record the requested submitted -> won transition without result grant or proof fields.
[$statusTender,$statusRound]=$createApprovedTender('status-won');
$statusReceipt=$submissionService->record(1,$w,$statusTender,$statusRound,$approval->version(1,$w,$statusTender),bin2hex(random_bytes(16)),'portal','Synthetic portal','Synthetic receipt','','2026-10-01T10:00');
$statusBefore=$pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.$statusReceipt)->fetch();
$statusVersion=$participation->version(1,$w,$statusTender);$statusKey=bin2hex(random_bytes(16));
repairAssert(isset($statusService->options($service->find(1,$w,$statusTender))['won']),'Won missing from submitted status');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.result',0)");
$blocked(fn()=>$statusService->change(1,$g,$statusTender,'won',$statusVersion,$statusKey),'Status crossed tenant');
$blocked(fn()=>$statusService->change(1,$w,$statusTender,'won',str_repeat('0',64),$statusKey),'Stale status accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$statusService->change(1,$w,$statusTender,'won',$statusVersion,$statusKey),'Reader changed result');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_status BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic status audit failure'");
try{$statusService->change(1,$w,$statusTender,'won',$statusVersion,$statusKey);throw new RuntimeException('Status audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_status');
repairAssert($service->find(1,$w,$statusTender)['status_code']==='submitted'&&$resultService->current(1,$w,$statusTender)===null,'Failed status left partial result');
$statusService->change(1,$w,$statusTender,'won',$statusVersion,$statusKey);$statusService->change(1,$w,$statusTender,'won',$statusVersion,$statusKey);
repairAssert($service->find(1,$w,$statusTender)['status_code']==='won','Status not persisted');
repairAssert(str_contains($statusService->history(1,$w,$statusTender)[0]['message'],'Gewonnen'),'Status audit not visible');
$statusResult=$resultService->current(1,$w,$statusTender);
repairAssert($statusResult['outcome']==='won'&&$statusResult['external_reference']===''&&str_contains($statusResult['note'],'Statusfeld'),'Manual result falsely claims external proof');
repairAssert($pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.$statusReceipt)->fetch()===$statusBefore,'Status changed receipt');
$blocked(fn()=>$statusService->change(1,$w,$statusTender,'lost',$statusVersion,$statusKey),'Replay changed status');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders.result'");
$archiveService->create(1,$w,$statusTender,(int)$statusResult['id'],$approval->version(1,$w,$statusTender),bin2hex(random_bytes(16)));
// Legacy submitted status has no structured receipt; do not fabricate one.
$statusLegacy=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);$pdo->prepare("UPDATE tenders SET status_code='submitted' WHERE id=?")->execute([$statusLegacy]);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');$legacyVersion=$participation->version(99,$w,$statusLegacy);$legacyKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");$blocked(fn()=>$statusService->change(99,$w,$statusLegacy,'won',$legacyVersion,$legacyKey),'Locked sysadmin changed status');$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');$blocked(fn()=>$statusService->change(99,$w,$statusLegacy,'won',$legacyVersion,$legacyKey),'Revoked sysadmin changed status');$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$statusService->change(99,$w,$statusLegacy,'won',$legacyVersion,$legacyKey);$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($service->find(1,$w,$statusLegacy)['status_code']==='won'&&$submissionService->current(1,$w,$statusLegacy)===null&&$resultService->current(1,$w,$statusLegacy)===null,'Legacy result fabricated receipt');
// Status selection replaces separate stop/resume action, retaining cycle closure and reason.
$legacyVersion=$participation->version(1,$w,$statusLegacy);$legacyKey=bin2hex(random_bytes(16));
$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey);$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey);
repairAssert(array_keys($statusService->options($service->find(1,$w,$statusLegacy)))===['not_offered','draft'],'Resume status choices changed');
$statusService->change(1,$w,$statusLegacy,'not_offered',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16)));
$blocked(fn()=>$statusService->change(1,$w,$statusLegacy,'draft',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16))),'Resume without reason accepted');
$statusService->change(1,$w,$statusLegacy,'draft',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16)),'New participation decision');
repairAssert($service->find(1,$w,$statusLegacy)['status_code']==='draft'&&!isset($statusService->options($service->find(1,$w,$statusLegacy))['won']),'Invalid won option outside submitted');
$blocked(fn()=>$statusService->change(1,$w,$statusLegacy,'won',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16))),'Draft directly marked won');
echo "Tender status: writer submitted-to-won, manual evidence, legacy rows, archive, immutable receipt, transaction rollback, tenants, sysadmin revocation, replay and dropdown stop/resume passed.\n";
