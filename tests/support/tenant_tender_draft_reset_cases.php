<?php
// Synthetic legacy done row, with original documents but no current workflow evidence.
$resetTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$resetDoc=$docs->store(1,$w,$resetTender,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$resetTender)),bin2hex(random_bytes(16)),'reset-original.txt','original','Keep these original bytes');
$pdo->prepare("UPDATE tenders SET status_code='done' WHERE id=?")->execute([$resetTender]);
$resetBefore=$service->find(1,$w,$resetTender);
$resetVersion=$participation->version(1,$w,$resetTender);$resetKey=bin2hex(random_bytes(16));
repairAssert(array_keys($statusService->options($resetBefore))===['done','draft','not_offered'],'Done reset option missing or existing option removed');
foreach([''," \t\n","\u{00A0}",str_repeat('ä',1001),"bad\x00value","\xff"] as $reason){
 try{$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey,$reason);throw new RuntimeException('Invalid reset reason accepted');}catch(InvalidArgumentException){}
}
$blocked(fn()=>$statusService->change(1,$g,$resetTender,'draft',$resetVersion,$resetKey,'Correction'),'Reset crossed tenant');
$blocked(fn()=>$statusService->change(1,$w,$resetTender,'draft',str_repeat('0',64),$resetKey,'Correction'),'Stale reset accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey,'Correction'),'Reader reset done');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_draft_reset BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reset audit failure'");
try{$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey,'Correction');throw new RuntimeException('Reset audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_draft_reset');
repairAssert($service->find(1,$w,$resetTender)===$resetBefore,'Failed reset changed tender');
$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey," Correction \n");
$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey,'Correction');
$resetAfter=$service->find(1,$w,$resetTender);
repairAssert($resetAfter['status_code']==='draft','Reset did not persist');
repairAssert(array_diff_key($resetBefore,array_flip(['status_code','updated_at']))===array_diff_key($resetAfter,array_flip(['status_code','updated_at'])),'Reset changed business fields');
repairAssert($docs->download(1,$w,$resetTender,$resetDoc)['bytes']==='Keep these original bytes','Reset changed original document');
repairAssert($participation->history(1,$w,$resetTender)[0]['reason']==='Correction','Reset reason missing in history');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_tender_write_audit WHERE tender_id=$resetTender AND operation='not_offer'")->fetchColumn()===0,'Reset invented non-participation');
$blocked(fn()=>$statusService->change(1,$w,$resetTender,'draft',$resetVersion,$resetKey,'Different reason'),'Reset replay changed reason');
// Current approval, prepared stand and evidence must block even if status is inconsistent.
[$guardTender,$guardRound]=$createApprovedTender('draft-reset-guard');
$guardExpected=$approval->version(1,$w,$guardTender);
$guardLink=$publicLinks->create(1,$w,$guardTender,$guardRound,$guardExpected,bin2hex(random_bytes(16)),1,14);
$pdo->prepare("UPDATE tenders SET status_code='done' WHERE id=?")->execute([$guardTender]);
$attemptReset=fn()=>$statusService->change(1,$w,$guardTender,'draft',$participation->version(1,$w,$guardTender),bin2hex(random_bytes(16)),'Correction');
foreach(['approved','pending','prepared'] as $guardStatus){
 $pdo->prepare('UPDATE tenant_tender_approvals SET status=?,mode=? WHERE id=?')->execute([$guardStatus,$guardStatus==='prepared'?'none':'any',$guardRound]);
 $blocked($attemptReset,'Current '.$guardStatus.' approval bypassed');
}
$pdo->prepare("UPDATE tenant_tender_approvals SET status='rejected',mode='any' WHERE id=?")->execute([$guardRound]);
$blocked($attemptReset,'Active customer link bypassed');
$pdo->prepare('UPDATE tenant_tender_public_links SET revoked_at=NOW(),revoked_by=1,revoke_reason=? WHERE id=?')->execute(['Synthetic correction',$guardLink['id']]);
$pdo->exec("INSERT INTO tenant_tender_deliveries(tenant_id,tender_id,approval_id,actor_id,request_key,payload_hash,package_sha256,status,recipient_contact_id,recipient,subject) VALUES($w,$guardTender,$guardRound,1,'".bin2hex(random_bytes(16))."','".str_repeat('1',64)."','".str_repeat('2',64)."','sending',1,'synthetic@example.invalid','Synthetic reset guard')");
$blocked($attemptReset,'Sending delivery bypassed');
$pdo->exec("UPDATE tenant_tender_deliveries SET status='uncertain' WHERE tender_id=$guardTender");
$blocked($attemptReset,'Uncertain delivery bypassed');
$pdo->exec("UPDATE tenant_tender_deliveries SET status='failed' WHERE tender_id=$guardTender");
$guardDecisions=$pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$guardRound)->fetchAll();
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$guardVersion=$participation->version(99,$w,$guardTender);$guardKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$statusService->change(99,$w,$guardTender,'draft',$guardVersion,$guardKey,'Correction'),'Locked sysadmin reset');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$statusService->change(99,$w,$guardTender,'draft',$guardVersion,$guardKey,'Correction'),'Revoked sysadmin reset');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$statusService->change(99,$w,$guardTender,'draft',$guardVersion,$guardKey,'Correction');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($service->find(1,$w,$guardTender)['status_code']==='draft','Global sysadmin without membership denied');
repairAssert($pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$guardRound)->fetchAll()===$guardDecisions,'Reset rewrote historical decisions');
[$evidenceTender,$evidenceRound]=$createApprovedTender('draft-reset-evidence');
$evidenceReceipt=$submissionService->record(1,$w,$evidenceTender,$evidenceRound,$approval->version(1,$w,$evidenceTender),bin2hex(random_bytes(16)),'portal','Synthetic portal','Synthetic receipt','','2026-10-01T10:00');
$evidenceResult=$resultService->record(1,$w,$evidenceTender,$evidenceReceipt,$approval->version(1,$w,$evidenceTender),bin2hex(random_bytes(16)),'won','Synthetic result','','','2026-10-01T10:01');
$pdo->prepare("UPDATE tenders SET status_code='done' WHERE id=?")->execute([$evidenceTender]);
$pdo->prepare("UPDATE tenant_tender_approvals SET status='rejected' WHERE id=?")->execute([$evidenceRound]);
$blocked(fn()=>$statusService->change(1,$w,$evidenceTender,'draft',$participation->version(1,$w,$evidenceTender),bin2hex(random_bytes(16)),'Correction'),'Active submission bypassed');
$pdo->prepare('INSERT INTO tenant_tender_submission_withdrawals(tenant_id,tender_id,submission_id,withdrawn_by,request_key,payload_hash,reason) VALUES(?,?,?,?,?,?,?)')->execute([$w,$evidenceTender,$evidenceReceipt,1,bin2hex(random_bytes(16)),str_repeat('1',64),'Synthetic inconsistency']);
$blocked(fn()=>$statusService->change(1,$w,$evidenceTender,'draft',$participation->version(1,$w,$evidenceTender),bin2hex(random_bytes(16)),'Correction'),'Active result bypassed');
echo "Done-to-draft reset: reason, persistence, evidence and document preservation, permissions, global sysadmin/revocation, tenant, stale form, replay, atomic rollback and active workflow/delivery guards passed.\n";
