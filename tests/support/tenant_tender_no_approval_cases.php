<?php
foreach(['369_workflow_approval_requirements.sql','370_tender_optional_approval.sql'] as $migration)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$migration)) as $sql)$pdo->exec($sql);
// Re-running does not change existing rounds or explicit policy values.
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/370_tender_optional_approval.sql')) as $sql)$pdo->exec($sql);
$policy=new App\Services\ApprovalRequirementService($pdo);
repairAssert($policy->available(),'Policy migration unavailable');
$pdo->exec("INSERT INTO roles(id,code) VALUES(799,'sales_internal')");
$pdo->exec("UPDATE roles SET offer_approval_required=0,tender_approval_required=0 WHERE id=799");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(1,799)');
repairAssert(!$policy->required(1,'offers',$w)&&!$policy->required(1,'tenders',$w),'Innendienst exemption missing');
$pdo->exec('UPDATE users SET tender_approval_required=1,offer_approval_required=1 WHERE id=1');
repairAssert($policy->required(1,'tenders',$w)&&$policy->required(1,'offers',$w),'User override ignored');
$at=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$expected=$approval->version(1,$w,$at);$key=bin2hex(random_bytes(16));
repairAssert($approval->submissionRound(1,$w,$at)===null,'Unconfirmed tender ready for submission');
$blocked(fn()=>$approval->confirmNoApproval(1,$w,$at,$expected,$key),'No documents confirmation accepted');
$av=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at));
$docs->store(1,$w,$at,$av,bin2hex(random_bytes(16)),'working.txt','working','Working file');
$blocked(fn()=>$approval->confirmNoApproval(1,$w,$at,$approval->version(1,$w,$at),$key),'Working-only package accepted');
$docs->store(1,$w,$at,$av,bin2hex(random_bytes(16)),'result.txt','final','Result file');
$expected=$approval->version(1,$w,$at);
$blocked(fn()=>$approval->confirmNoApproval(1,$g,$at,$expected,$key),'Cross tenant confirmation');
$blocked(fn()=>$approval->confirmNoApproval(1,$w,$at,str_repeat('0',64),$key),'Stale confirmation');
$pdo->exec("CREATE TRIGGER reject_no_approval BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic confirmation failure'");
try{$approval->confirmNoApproval(1,$w,$at,$expected,$key);throw new RuntimeException('Missing atomic audit');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_no_approval');
repairAssert($approval->current(1,$w,$at)===null,'Failed confirmation left round');
$confirmed=$approval->confirmNoApproval(1,$w,$at,$expected,$key);
repairAssert($approval->confirmNoApproval(1,$w,$at,$expected,$key)===$confirmed,'Confirmation replay changed round');
repairAssert($approval->current(1,$w,$at)['status']==='prepared'&&$approval->current(1,$w,$at)['decisions']===[],'Fabricated reviewer approval');
repairAssert($approval->submissionRound(1,$w,$at)===$confirmed,'Confirmed submission hidden');
$blocked(fn()=>$approval->approvedDownload(1,$w,$at,$confirmed),'Unreviewed package called approved');
repairAssert(str_starts_with($approval->packageDownload(1,$w,$at,$confirmed)['bytes'],'PK'),'Prepared package missing');
$audit=json_decode($pdo->query("SELECT new_data FROM tenant_tender_write_audit WHERE tender_id=$at AND operation='no_review'")->fetchColumn(),true);
repairAssert($audit['approval_required']===true&&$audit['confirmation']==='no_approval_required','Override not audited');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$blocked(fn()=>$approval->confirmNoApproval(1,$w,$at,$expected,$key),'Inactive replay accepted');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',0)");
$blocked(fn()=>$approval->confirmNoApproval(1,$w,$at,$expected,$key),'Revoked confirmation replay');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$submissionService=new App\Tenancy\TenantTenderSubmission($pdo,$root);
$submissionId=$submissionService->record(1,$w,$at,$confirmed,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'portal','Synthetic portal','Synthetic confirmation','','2026-10-01T10:00');
repairAssert($submissionId>0&&$service->find(1,$w,$at)['status_code']==='submitted','Confirmed portal submission failed');
$pdo->exec('UPDATE users SET tender_approval_required=NULL,offer_approval_required=NULL WHERE id=1');
echo "Tender confirmation: explicit override, truthful package, migration replay, role/user policy, tenant bounds, stale state, rollback, inactive/revoked replay and portal submission passed.\n";
$resultService=new App\Tenancy\TenantTenderResult($pdo,$root);
$resultId=$resultService->record(1,$w,$at,$submissionId,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'won','Synthetic award','','','2026-10-01T10:00');
$archiveService=new App\Tenancy\TenantTenderArchive($pdo,$root);
$archiveId=$archiveService->create(1,$w,$at,$resultId,$approval->version(1,$w,$at),bin2hex(random_bytes(16)));
repairAssert($archiveId>0,'Prepared package completion archive missing');
// Global policy edits must be atomic, conflict-aware and live-authorized.
$pdo->exec("INSERT INTO permissions(id,code) VALUES(799,'users.manage')");
$pdo->exec('INSERT INTO role_permissions(role_id,permission_id) VALUES(799,799)');
$pdo->beginTransaction();$policy->save(1,'user',2,['offers'=>0,'tenders'=>1],['offers'=>null,'tenders'=>null]);$pdo->commit();
repairAssert(!$policy->required(2,'offers',$w)&&$policy->required(2,'tenders',$w),'Saved personal policy lost after reload');
$pdo->beginTransaction();try{$blocked(fn()=>$policy->save(1,'user',2,['offers'=>1],['offers'=>null]),'Stale policy overwrite');}finally{$pdo->rollBack();}
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=799');
$pdo->beginTransaction();try{$blocked(fn()=>$policy->save(1,'user',2,['offers'=>1],['offers'=>0]),'Revoked policy manager still wrote');}finally{$pdo->rollBack();}
repairAssert(App\Services\ApprovalRequirementService::input([])===[],'Already-open old form overwrites policy');
echo "Prepared result/archive and policy editor persistence, conflict and live role revocation passed.\n";
$pdo->exec('INSERT IGNORE INTO user_roles(user_id,role_id) VALUES(99,99)');
$pdo->exec("UPDATE roles SET code='global_operator',name='Sysadmin' WHERE id=99");
$pdo->beginTransaction();$policy->save(99,'user',2,['offers'=>0],['offers'=>0]);$pdo->commit();
$policy->saveTenantRole(99,$w,2,'offers',0,null);
repairAssert(!$policy->required(1,'offers',$w),'Tenant role standard not effective');
$blocked(fn()=>$policy->saveTenantRole(99,$w,2,'offers',1,null),'Stale tenant policy accepted');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$policy->saveTenantRole(99,$w,2,'offers',1,0),'Inactive sysadmin changed policy');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$pdo->beginTransaction();try{$blocked(fn()=>$policy->save(99,'user',2,['offers'=>0],['offers'=>0]),'Revoked global sysadmin changed policy');}finally{$pdo->rollBack();}
$pdo->exec("UPDATE roles SET code='sysadmin' WHERE id=99");
$blocked(fn()=>$policy->saveTenantRole(99,$w,2,'offers',1,0),'Revoked sysadmin changed policy');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$noReviewTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$docs->store(1,$w,$noReviewTender,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$noReviewTender)),bin2hex(random_bytes(16)),'delivery.txt','final','Synthetic no-review delivery');
$noReviewRound=$approval->confirmNoApproval(1,$w,$noReviewTender,$approval->version(1,$w,$noReviewTender),bin2hex(random_bytes(16)));
$publicLinks=new App\Tenancy\TenantTenderPublicLink($pdo,$root);
$noReviewLink=$publicLinks->create(1,$w,$noReviewTender,$noReviewRound,$approval->version(1,$w,$noReviewTender),bin2hex(random_bytes(16)),1,14);
repairAssert(str_starts_with($publicLinks->publicGrantAccess($noReviewLink['id'],hash('sha256',$noReviewLink['token']),'weconnect.wenzel-logistics.com')['bytes'],'PK'),'Prepared public package not downloadable');
$exemptTransport=new class implements App\Services\MailTransport {public int $count=0;public function send(App\Services\MailMessage $m):bool{++$this->count;return true;}};
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($mailSettings,JSON_THROW_ON_ERROR),$w]);
$delivery=new App\Tenancy\TenantTenderDelivery($pdo,$root,$exemptTransport);$deliveryKey=bin2hex(random_bytes(16));$deliveryExpected=$approval->version(1,$w,$noReviewTender);
repairAssert($delivery->send(1,$w,$noReviewTender,$noReviewRound,$deliveryExpected,$deliveryKey,1,'Synthetic subject','Synthetic message {download.url}')==='sent','Prepared email submission failed');
repairAssert($delivery->send(1,$w,$noReviewTender,$noReviewRound,$deliveryExpected,$deliveryKey,1,'Synthetic subject','Synthetic message {download.url}')==='sent'&&$exemptTransport->count===1,'Prepared replay resent mail');
echo "Tenant policy admin/sysadmin revocation, prepared public download and simulated email delivery passed.\n";
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');

$preparedReceipt=(new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$noReviewTender);
$preparedLink=(int)$pdo->query('SELECT id FROM tenant_tender_public_links WHERE tender_id='.$noReviewTender.' ORDER BY id DESC LIMIT 1')->fetchColumn();
$publicLinks->revoke(1,$w,$noReviewTender,$preparedLink,'Replace prepared delivery link',bin2hex(random_bytes(16)));
repairAssert($delivery->sendableRound(1,$w,$noReviewTender)===$noReviewRound,'Prepared revoked link did not unlock resend');
repairAssert($delivery->send(1,$w,$noReviewTender,$noReviewRound,$approval->version(1,$w,$noReviewTender),bin2hex(random_bytes(16)),1,'Prepared repeat','{download.url}')==='sent'&&$exemptTransport->count===2,'Prepared resend failed');
repairAssert((new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$noReviewTender)===$preparedReceipt&&$approval->current(1,$w,$noReviewTender)['status']==='prepared','Prepared resend changed receipt or fabricated approval');
echo "Tender resend without approval: explicit confirmation retained, immutable receipt and fresh link passed.\n";

// An explicitly prepared submission must also remain reusable after mail without a link.
$preparedLink=(int)$pdo->query('SELECT id FROM tenant_tender_public_links WHERE tender_id='.$noReviewTender.' ORDER BY id DESC LIMIT 1')->fetchColumn();
$publicLinks->revoke(1,$w,$noReviewTender,$preparedLink,'Synthetic message-only sequence',bin2hex(random_bytes(16)));
for($noLinkCycle=0;$noLinkCycle<2;$noLinkCycle++){
 repairAssert($delivery->send(1,$w,$noReviewTender,$noReviewRound,$approval->version(1,$w,$noReviewTender),bin2hex(random_bytes(16)),1,'Prepared message','Message',[])==='sent','Prepared no-link repeat failed');
 repairAssert($delivery->sendableRound(1,$w,$noReviewTender)===$noReviewRound,'Prepared no-link mail blocks next send');
 repairAssert((new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$noReviewTender)===$preparedReceipt&&$approval->current(1,$w,$noReviewTender)['status']==='prepared','Prepared no-link repeat changed receipt/approval');
}
echo "Prepared no-link resend: repeated messages without fabricated approval or changed receipt passed.\n";
