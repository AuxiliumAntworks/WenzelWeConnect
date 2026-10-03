<?php
// Synthetic-only regression: preserve receipts, replace revoked delivery links, never send externally.
$receiptService=new App\Tenancy\TenantTenderSubmission($pdo,$root);
$receiptBefore=$receiptService->current(1,$w,$linkTender);
repairAssert($delivery->sendableRound(1,$w,$linkTender)===null,'Active sent link permits repeat');
$blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Repeat',$linkBody),'Direct duplicate with active link accepted');
// An unrelated revoked link must not unlock the successful delivery.
$unrelated=$publicLinks->create(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,14);
$publicLinks->revoke(1,$w,$linkTender,$unrelated['id'],'Unrelated link',bin2hex(random_bytes(16)));
repairAssert($delivery->sendableRound(1,$w,$linkTender)===null,'Unrelated revoked link unlocked resend');
$publicLinks->revoke(1,$w,$linkTender,(int)$linkRow['id'],'Replace sent link',bin2hex(random_bytes(16)));
repairAssert($delivery->sendableRound(1,$w,$linkTender)===$linkRound,'Revoked delivery link did not unlock form');
$blocked(fn()=>$publicLinks->publicAccess((int)$linkRow['id'],$linkFragment['token'],'download','weconnect.wenzel-logistics.com'),'Old revoked token remained valid');
$resendExpected=$approval->version(1,$w,$linkTender);$resendKey=bin2hex(random_bytes(16));$countBefore=count($transport->messages);
$blocked(fn()=>$delivery->send(1,$g,$linkTender,$linkRound,$resendExpected,$resendKey,1,'Repeat',$linkBody),'Resend crossed tenant');
$blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,str_repeat('0',64),$resendKey,1,'Repeat',$linkBody),'Stale resend accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.delivery',0)");
repairAssert($delivery->sendableRound(1,$w,$linkTender)===null,'Revoked delivery right exposed form');
$blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,$resendExpected,$resendKey,1,'Repeat',$linkBody),'Revoked delivery right sent');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.delivery'");
// Completion has no new receipt insert; preserve the complete original row.
$originalReceipt=$pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.(int)$receiptBefore['id'])->fetch();
repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$resendExpected,$resendKey,1,'Repeat',$linkBody)==='sent','Resend after revocation failed');
repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$resendExpected,$resendKey,1,'Repeat',$linkBody)==='sent'&&count($transport->messages)===$countBefore+1,'Resend replay sent twice');
repairAssert($originalReceipt===$pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.(int)$receiptBefore['id'])->fetch(),'Resend changed historical receipt');
$latest=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetch();
repairAssert($latest['id']!==$linkRow['id']&&$latest['token_hash']!==$linkRow['token_hash']&&$latest['revoked_at']===null,'Resend reactivated old link');
repairAssert($delivery->history(1,$w,$linkTender)[0]['submission_id']===$receiptBefore['id']&&$receiptService->current(1,$w,$linkTender)===$receiptBefore,'Resend lost original evidence association');
repairAssert($delivery->sendableRound(1,$w,$linkTender)===null,'Historical revoked link permits repeated sends with new active link');
$blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,$resendExpected,bin2hex(random_bytes(16)),1,'Stale concurrent form',$linkBody),'Concurrent/stale fresh form bypassed new active link');
// Repeat the reported sequence several times, preserving the original evidence each time.
for($cycle=0;$cycle<3;$cycle++){
 $latest=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetch();
 $publicLinks->revoke(1,$w,$linkTender,(int)$latest['id'],'Repeated revocation '.$cycle,bin2hex(random_bytes(16)));
 repairAssert($delivery->sendableRound(1,$w,$linkTender)===$linkRound,'Repeated revocation did not unlock form');
 $beforeRepeat=count($transport->messages);
 repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Repeat cycle '.$cycle,$linkBody)==='sent','Repeated revoked-link send failed');
 $freshLink=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetch();
 $freshDelivery=$pdo->query('SELECT * FROM tenant_tender_deliveries WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetch();
 $sentBytes=file_get_contents($root.'/storage/tender_public_packages/'.$freshLink['storage_path']);
 repairAssert($transport->messages[$beforeRepeat]->attachments===[],'Repeat mail attached documents');
 repairAssert($freshLink['package_sha256']===hash('sha256',$sentBytes)&&$freshDelivery['package_sha256']===$freshLink['package_sha256']&&file_get_contents($root.'/storage/tender_public_packages/'.$freshLink['storage_path'])===$sentBytes,'Repeat link and mail are not the exact same ZIP');
 repairAssert($freshLink['token_hash']!==$latest['token_hash']&&$freshLink['revoked_at']===null&&$delivery->sendableRound(1,$w,$linkTender)===null,'Repeat did not create a fresh protected link');
 repairAssert($originalReceipt===$pdo->query('SELECT * FROM tenant_tender_submissions WHERE id='.(int)$receiptBefore['id'])->fetch(),'Repeated send changed historical evidence');
}
echo "Repeated revocation/resend cycles: fresh links, exact shared ZIP bytes and immutable receipt passed.\n";
// Both possible resolutions remain usable for a resend while status stays submitted.
foreach(['confirmed_failed','confirmed_sent'] as $resolution){
 $latest=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetch();
 if($latest['revoked_at']===null)$publicLinks->revoke(1,$w,$linkTender,(int)$latest['id'],'Resend regression',bin2hex(random_bytes(16)));
 $transport->fail=true;
 repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Uncertain repeat',$linkBody)==='uncertain','Uncertain resend missing');
 $attempt=$delivery->history(1,$w,$linkTender)[0];
 repairAssert($delivery->sendableRound(1,$w,$linkTender)===null,'Uncertain resend exposes another form');
 $blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Duplicate uncertain repeat',$linkBody),'Uncertain resend permitted duplicate');
 repairAssert($delivery->reconcile(1,$w,$linkTender,(int)$attempt['id'],$resolution,'Synthetic transport evidence',bin2hex(random_bytes(16)))===($resolution==='confirmed_sent'?'sent':'failed'),'Resend reconciliation failed');
 repairAssert($receiptService->current(1,$w,$linkTender)===$receiptBefore&&$service->find(1,$w,$linkTender)['status_code']==='submitted','Resend reconciliation changed receipt/status');
}
$transport->fail=false;
// Sysadmin without memberships, plus locked account and live role revocation.
$latest=$pdo->query('SELECT id FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetchColumn();
$publicLinks->revoke(1,$w,$linkTender,(int)$latest,'Sysadmin repeat',bin2hex(random_bytes(16)));
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($delivery->sendableRound(99,$w,$linkTender)===$linkRound,'Sysadmin without membership denied resend');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$delivery->send(99,$w,$linkTender,$linkRound,$resendExpected,bin2hex(random_bytes(16)),1,'Locked repeat',$linkBody),'Locked sysadmin resent');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$delivery->send(99,$w,$linkTender,$linkRound,$resendExpected,bin2hex(random_bytes(16)),1,'Revoked repeat',$linkBody),'Revoked sysadmin resent');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($delivery->send(99,$w,$linkTender,$linkRound,$approval->version(99,$w,$linkTender),bin2hex(random_bytes(16)),1,'Sysadmin repeat',$linkBody)==='sent','Sysadmin resend failed');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
echo "Tender revoked-link resend: own/latest link, immutable receipt, new token, replay/concurrent forms, uncertain outcomes, tenant/rights/stale checks and live sysadmin passed.\n";
// Atomic preparation failure must preserve the existing receipt and not create another link.
$latest=(int)$pdo->query('SELECT id FROM tenant_tender_public_links WHERE tender_id='.$linkTender.' ORDER BY id DESC LIMIT 1')->fetchColumn();
$publicLinks->revoke(1,$w,$linkTender,$latest,'Rollback and stop case',bin2hex(random_bytes(16)));
$beforeLinks=$linkCount();$beforeMessages=count($transport->messages);
$pdo->exec("CREATE TRIGGER reject_repeat_attempt BEFORE INSERT ON tenant_tender_deliveries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic resend rollback'");
try{$delivery->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Rollback repeat',$linkBody);throw new RuntimeException('Resend rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_repeat_attempt');
repairAssert($linkCount()===$beforeLinks&&count($transport->messages)===$beforeMessages&&$receiptService->current(1,$w,$linkTender)===$receiptBefore,'Resend rollback damaged evidence or sent');
$stopDuringRepeat=new class($pdo,$w,$linkTender) implements App\Services\MailTransport {
 public function __construct(private PDO $pdo,private int $tenant,private int $tender){}
 public function send(App\Services\MailMessage $message):bool{$p=new App\Tenancy\TenantTenderParticipation($this->pdo);$p->change(1,$this->tenant,$this->tender,'not_offer',$p->version(1,$this->tenant,$this->tender),bin2hex(random_bytes(16)),'Synthetic stop during resend');return true;}
};
$stoppedRepeat=new App\Tenancy\TenantTenderDelivery($pdo,$root,$stopDuringRepeat);
repairAssert($stoppedRepeat->send(1,$w,$linkTender,$linkRound,$approval->version(1,$w,$linkTender),bin2hex(random_bytes(16)),1,'Repeat stopped in flight',$linkBody)==='sent','Stopping in-flight resend lost real delivery evidence');
repairAssert($service->find(1,$w,$linkTender)['status_code']==='not_offered'&&$stoppedRepeat->history(1,$w,$linkTender)[0]['submission_id']===$receiptBefore['id'],'Resend completion reopened stopped participation');
echo "Tender resend preparation rollback and participation stop during transport passed.\n";
