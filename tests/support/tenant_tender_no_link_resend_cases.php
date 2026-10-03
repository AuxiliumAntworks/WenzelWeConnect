<?php
// Covers the reported sequence: revoke a link, send without files, then send again.
$receiptService=new App\Tenancy\TenantTenderSubmission($pdo,$root);
foreach([[$selectionTender,$selectionRound],[$emptyTender,$emptyRound]] as [$noLinkTender,$noLinkRound]){
 $receipt=$receiptService->current(1,$w,$noLinkTender);
 repairAssert($delivery->sendableRound(1,$w,$noLinkTender)===$noLinkRound,'Successful mail without a link blocks the next send');
 $expected=$approval->version(1,$w,$noLinkTender);$key=bin2hex(random_bytes(16));$before=count($transport->messages);
 $blocked(fn()=>$delivery->send(1,$g,$noLinkTender,$noLinkRound,$expected,$key,1,'Next mail','Message',[]),'No-link resend crossed tenant');
 $blocked(fn()=>$delivery->send(1,$w,$noLinkTender,$noLinkRound,str_repeat('0',64),$key,1,'Next mail','Message',[]),'No-link resend ignored stale document version');
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.delivery',0)");
 repairAssert($delivery->sendableRound(1,$w,$noLinkTender)===null,'Revoked send permission exposes no-link resend');
 $blocked(fn()=>$delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,$key,1,'Next mail','Message',[]),'Revoked permission allowed no-link resend');
 $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.delivery'");
 repairAssert(count($transport->messages)===$before,'Denied no-link resend contacted transport');
 for($cycle=0;$cycle<2;$cycle++){
  $key=bin2hex(random_bytes(16));$before=count($transport->messages);
  repairAssert($delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,$key,1,'Next mail','Message',[])==='sent','Repeated message-only mail failed');
  repairAssert($delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,$key,1,'Next mail','Message',[])==='sent'&&count($transport->messages)===$before+1,'No-link replay sent twice');
  repairAssert($receiptService->current(1,$w,$noLinkTender)===$receipt&&$delivery->history(1,$w,$noLinkTender)[0]['submission_id']===$receipt['id'],'No-link resend changed original receipt');
 }
 // Creating a new link must reapply the existing active-link restriction.
 repairAssert($delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,bin2hex(random_bytes(16)),1,'With documents','{download.url}')==='sent','Document mail after message-only mail failed');
 repairAssert($delivery->sendableRound(1,$w,$noLinkTender)===null,'Active new link permits another send');
 $blocked(fn()=>$delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,bin2hex(random_bytes(16)),1,'Blocked mail','Message',[]),'Empty selection bypassed active link');
 $latest=$publicLinks->listing(1,$w,$noLinkTender)[0];
 $publicLinks->revoke(1,$w,$noLinkTender,(int)$latest['id'],'Synthetic no-link regression',bin2hex(random_bytes(16)));
 // A running/uncertain resend remains blocked even when no link exists.
 $transport->fail=true;$key=bin2hex(random_bytes(16));
 repairAssert($delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,$key,1,'Uncertain message','Message',[])==='uncertain','No-link uncertainty lost');
 $transport->fail=false;$attempt=$delivery->history(1,$w,$noLinkTender)[0];
 repairAssert($delivery->sendableRound(1,$w,$noLinkTender)===null,'Uncertain no-link send exposed form');
 $blocked(fn()=>$delivery->send(1,$w,$noLinkTender,$noLinkRound,$expected,bin2hex(random_bytes(16)),1,'Duplicate uncertain','Message',[]),'Uncertain no-link send allowed repeat');
 $delivery->reconcile(1,$w,$noLinkTender,(int)$attempt['id'],'confirmed_sent','Synthetic transport confirmation',bin2hex(random_bytes(16)));
 repairAssert($delivery->sendableRound(1,$w,$noLinkTender)===$noLinkRound&&$receiptService->current(1,$w,$noLinkTender)===$receipt,'Confirmed no-link resend did not retain receipt/unlock');
}
// Same live global authority on the newly usable path, without any membership/grant.
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($delivery->sendableRound(99,$w,$emptyTender)===$emptyRound,'Global sysadmin denied no-link resend');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
repairAssert($delivery->sendableRound(99,$w,$emptyTender)===null,'Locked sysadmin sees no-link resend');
$blocked(fn()=>$delivery->send(99,$w,$emptyTender,$emptyRound,$emptyExpected,bin2hex(random_bytes(16)),1,'Locked','Message',[]),'Locked sysadmin sent no-link mail');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($delivery->sendableRound(99,$w,$emptyTender)===null,'Revoked sysadmin sees no-link resend');
$blocked(fn()=>$delivery->send(99,$w,$emptyTender,$emptyRound,$emptyExpected,bin2hex(random_bytes(16)),1,'Revoked','Message',[]),'Revoked sysadmin sent no-link mail');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($delivery->send(99,$w,$emptyTender,$emptyRound,$approval->version(99,$w,$emptyTender),bin2hex(random_bytes(16)),1,'Sysadmin','Message',[])==='sent','Global sysadmin no-link resend failed');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
echo "No-link resend: repeated messages, immutable receipt, replay, active-link/uncertainty blocks, tenants, rights and live sysadmin passed.\n";
