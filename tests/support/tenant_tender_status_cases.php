<?php
$statusService=new App\Tenancy\TenantTenderStatus($pdo);
foreach(['won','lost'] as $statusOutcome){
$statusReason=$statusOutcome==='lost'?'Preis des anderen Anbieters war günstiger.':'';
// Every writer can record the requested submitted -> won/lost transition without result grant or proof fields.
[$statusTender,$statusRound]=$createApprovedTender('status-'.$statusOutcome);
$statusReceipt=$submissionService->record(1,$w,$statusTender,$statusRound,$approval->version(1,$w,$statusTender),bin2hex(random_bytes(16)),'portal','Synthetic portal','Synthetic receipt','','2026-10-01T10:00');
$statusBefore=$pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.$statusReceipt)->fetch();
$statusVersion=$participation->version(1,$w,$statusTender);$statusKey=bin2hex(random_bytes(16));
repairAssert(isset($statusService->options($service->find(1,$w,$statusTender))[$statusOutcome]),'Result missing from submitted status');
if($statusOutcome==='lost'){
    $pdo->exec("INSERT INTO tender_statuses VALUES(98,'lost','Verloren',0,98)");
    repairAssert(!isset($statusService->options($service->find(1,$w,$statusTender))['lost']),'Disabled lost offered');
    $blocked(fn()=>$statusService->change(1,$w,$statusTender,'lost',$statusVersion,$statusKey,$statusReason),'Disabled lost saved');
    $pdo->exec("UPDATE tender_statuses SET is_active=1 WHERE code='lost'");
    foreach([''," \t\n", "\u{00A0}",str_repeat('ä',1001),"bad\x00value","\xff"] as $invalidReason){
        try{$statusService->change(1,$w,$statusTender,'lost',$statusVersion,$statusKey,$invalidReason);throw new RuntimeException('Invalid loss reason accepted');}catch(InvalidArgumentException){}
        repairAssert($service->find(1,$w,$statusTender)['status_code']==='submitted'&&$resultService->current(1,$w,$statusTender)===null,'Invalid reason changed status/result');
    }

}

$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.result',0)");
$blocked(fn()=>$statusService->change(1,$g,$statusTender,$statusOutcome,$statusVersion,$statusKey,$statusReason),'Status crossed tenant');
$blocked(fn()=>$statusService->change(1,$w,$statusTender,$statusOutcome,str_repeat('0',64),$statusKey,$statusReason),'Stale status accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$statusService->change(1,$w,$statusTender,$statusOutcome,$statusVersion,$statusKey,$statusReason),'Reader changed result');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_status BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic status audit failure'");
try{$statusService->change(1,$w,$statusTender,$statusOutcome,$statusVersion,$statusKey,$statusReason);throw new RuntimeException('Status audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_status');
repairAssert($service->find(1,$w,$statusTender)['status_code']==='submitted'&&$resultService->current(1,$w,$statusTender)===null,'Failed status left partial result');
$statusService->change(1,$w,$statusTender,$statusOutcome,$statusVersion,$statusKey," \u{00A0}".$statusReason." \n");$statusService->change(1,$w,$statusTender,$statusOutcome,$statusVersion,$statusKey,$statusReason);
repairAssert($service->find(1,$w,$statusTender)['status_code']===$statusOutcome,'Status not persisted');
repairAssert(str_contains($statusService->history(1,$w,$statusTender)[0]['message'],($statusOutcome==='won'?'Gewonnen':'Verloren')),'Status audit not visible');
$statusResult=$resultService->current(1,$w,$statusTender);
repairAssert($statusResult['outcome']===$statusOutcome&&$statusResult['external_reference']===''&&str_contains($statusResult['note'],'Statusfeld'),'Manual result falsely claims external proof');
repairAssert($statusResult['reason']===($statusReason?:null),'Loss reason not persisted in result');
$statusAudit=json_decode($pdo->query("SELECT new_data FROM tenant_tender_write_audit WHERE tenant_id=$w AND tender_id=$statusTender AND operation='status' ORDER BY id DESC LIMIT 1")->fetchColumn(),true);
repairAssert(($statusAudit['reason']??'')===$statusReason,'Loss reason not persisted in audit');
if($statusOutcome==='lost'){
    repairAssert(str_contains($statusService->history(1,$w,$statusTender)[0]['message'],$statusReason),'Loss reason missing from history');
    $blocked(fn()=>$statusService->change(1,$w,$statusTender,'lost',$statusVersion,$statusKey,'Different reason'),'Replay changed loss reason');
    $statusService->change(1,$w,$statusTender,'lost',$participation->version(1,$w,$statusTender),bin2hex(random_bytes(16)));
    repairAssert($resultService->current(1,$w,$statusTender)['reason']===$statusReason,'No-op changed loss reason');
}
repairAssert($pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.$statusReceipt)->fetch()===$statusBefore,'Status changed receipt');
$blocked(fn()=>$statusService->change(1,$w,$statusTender,($statusOutcome==='won'?'lost':'won'),$statusVersion,$statusKey,$statusReason),'Replay changed status');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders.result'");
$archiveService->create(1,$w,$statusTender,(int)$statusResult['id'],$approval->version(1,$w,$statusTender),bin2hex(random_bytes(16)));
// Legacy submitted status has no structured receipt; do not fabricate one.
$statusLegacy=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);$pdo->prepare("UPDATE tenders SET status_code='submitted' WHERE id=?")->execute([$statusLegacy]);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');$legacyVersion=$participation->version(99,$w,$statusLegacy);$legacyKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");$blocked(fn()=>$statusService->change(99,$w,$statusLegacy,$statusOutcome,$legacyVersion,$legacyKey,$statusReason),'Locked sysadmin changed status');$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');$blocked(fn()=>$statusService->change(99,$w,$statusLegacy,$statusOutcome,$legacyVersion,$legacyKey,$statusReason),'Revoked sysadmin changed status');$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$statusService->change(99,$w,$statusLegacy,$statusOutcome,$legacyVersion,$legacyKey,$statusReason);$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($service->find(1,$w,$statusLegacy)['status_code']===$statusOutcome&&$submissionService->current(1,$w,$statusLegacy)===null&&$resultService->current(1,$w,$statusLegacy)===null,'Legacy result fabricated receipt');
if($statusOutcome==='lost')repairAssert(str_contains($statusService->history(1,$w,$statusLegacy)[0]['message'],$statusReason),'Legacy loss reason missing from history');
// Status selection replaces separate stop/resume action, retaining cycle closure and reason.
$legacyVersion=$participation->version(1,$w,$statusLegacy);$legacyKey=bin2hex(random_bytes(16));
foreach([''," \t\n", "\u{00A0}",str_repeat('ä',1001),"bad\x00value","\xff"] as $invalidReason){
    try{$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey,$invalidReason);throw new RuntimeException('Invalid not-offered reason accepted');}catch(InvalidArgumentException){}
    repairAssert($service->find(1,$w,$statusLegacy)['status_code']===$statusOutcome,'Invalid not-offered reason changed status');
}
$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey,'Keine passende Kapazität.');$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey,'Keine passende Kapazität.');
repairAssert($participation->history(1,$w,$statusLegacy)[0]['reason']==='Keine passende Kapazität.','Not-offered reason missing after readback');
$blocked(fn()=>$statusService->change(1,$w,$statusLegacy,'not_offered',$legacyVersion,$legacyKey,'Anderer Grund'),'Not-offered replay changed reason');
repairAssert(array_keys($statusService->options($service->find(1,$w,$statusLegacy)))===['not_offered','draft'],'Resume status choices changed');
$statusService->change(1,$w,$statusLegacy,'not_offered',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16)));
$blocked(fn()=>$statusService->change(1,$w,$statusLegacy,'draft',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16))),'Resume without reason accepted');
$statusService->change(1,$w,$statusLegacy,'draft',$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16)),'New participation decision');
repairAssert($service->find(1,$w,$statusLegacy)['status_code']==='draft'&&!isset($statusService->options($service->find(1,$w,$statusLegacy))[$statusOutcome]),'Invalid result option outside submitted');
$blocked(fn()=>$statusService->change(1,$w,$statusLegacy,$statusOutcome,$participation->version(1,$w,$statusLegacy),bin2hex(random_bytes(16))),'Draft directly marked as result');
}
echo "Tender status: won/lost; writer submitted-to-result, manual evidence, legacy rows, archive, immutable receipt, transaction rollback, tenants, sysadmin revocation, replay and dropdown stop/resume passed.\n";

// Overview uses the capture status catalogue for unlocked states, saving only status.
$manualTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$manualBefore=$service->find(1,$w,$manualTender);
repairAssert($statusService->options($manualBefore)===$service->statuses()+[$manualBefore['status_code']=>$manualBefore['status_code']],'Overview/capture manual options differ');
$manualVersion=$participation->version(1,$w,$manualTender);$manualKey=bin2hex(random_bytes(16));
$blocked(fn()=>$statusService->changeManual(1,$g,$manualTender,'review',$manualVersion,$manualKey),'Manual status crossed tenant');
$blocked(fn()=>$statusService->changeManual(1,$w,$manualTender,'review',str_repeat('0',64),$manualKey),'Stale manual status accepted');
foreach(['approval','submitted','done','won','lost','unknown'] as $forbidden){
    try{$statusService->changeManual(1,$w,$manualTender,$forbidden,$manualVersion,$manualKey);throw new RuntimeException('Forbidden manual target accepted: '.$forbidden);}catch(InvalidArgumentException){}
}
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$statusService->changeManual(1,$w,$manualTender,'review',$manualVersion,$manualKey),'Reader changed manual status');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_manual_status BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try{$statusService->changeManual(1,$w,$manualTender,'review',$manualVersion,$manualKey);throw new RuntimeException('Manual audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_manual_status');
repairAssert($service->find(1,$w,$manualTender)===$manualBefore,'Failed manual audit changed row');
$statusService->changeManual(1,$w,$manualTender,'review',$manualVersion,$manualKey);
$statusService->changeManual(1,$w,$manualTender,'review',$manualVersion,$manualKey);
$manualAfter=$service->find(1,$w,$manualTender);
repairAssert($manualAfter['status_code']==='review','Manual status not persisted');
repairAssert(array_diff_key($manualBefore,array_flip(['status_code','updated_at']))===array_diff_key($manualAfter,array_flip(['status_code','updated_at'])),'Manual status changed unrelated tender fields');
$blocked(fn()=>$statusService->changeManual(1,$w,$manualTender,'draft',$manualVersion,$manualKey),'Replay changed manual status');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$manualVersion=$participation->version(99,$w,$manualTender);$manualKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");$blocked(fn()=>$statusService->changeManual(99,$w,$manualTender,'draft',$manualVersion,$manualKey),'Locked sysadmin changed manual status');$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');$blocked(fn()=>$statusService->changeManual(99,$w,$manualTender,'draft',$manualVersion,$manualKey),'Revoked sysadmin changed manual status');$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$statusService->changeManual(99,$w,$manualTender,'draft',$manualVersion,$manualKey);$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($service->find(1,$w,$manualTender)['status_code']==='draft','Sysadmin manual draft transition failed');
foreach(['approval','submitted','won','lost','not_offered','done'] as $locked){
    $pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$locked,$manualTender]);
    $blocked(fn()=>$statusService->changeManual(1,$w,$manualTender,'review',$participation->version(1,$w,$manualTender),bin2hex(random_bytes(16))),'Locked workflow bypassed: '.$locked);
}
$pdo->prepare("UPDATE tenders SET status_code='draft' WHERE id=?")->execute([$manualTender]);
$manualVersion=$participation->version(1,$w,$manualTender);$manualKey=bin2hex(random_bytes(16));
try{$statusService->changeManual(1,$w,$manualTender,'not_offered',$manualVersion,$manualKey);throw new RuntimeException('Manual stop without reason accepted');}catch(InvalidArgumentException){}
$statusService->changeManual(1,$w,$manualTender,'not_offered',$manualVersion,$manualKey,'Keine Kapazität für die Ausschreibung.');
$statusService->changeManual(1,$w,$manualTender,'not_offered',$manualVersion,$manualKey,'Keine Kapazität für die Ausschreibung.');
repairAssert($service->find(1,$w,$manualTender)['status_code']==='not_offered','Manual stop not persisted');
repairAssert($participation->history(1,$w,$manualTender)[0]['reason']==='Keine Kapazität für die Ausschreibung.','Manual stop lost reason');
echo "Overview manual status: capture options, save/readback, field preservation, replay, stale form, audit rollback, locked workflows, reason, reader, tenant and sysadmin revocation passed.\n";

require __DIR__.'/tenant_tender_draft_reset_cases.php';
