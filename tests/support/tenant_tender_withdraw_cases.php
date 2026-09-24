<?php
$withdrawRequest=$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),2,'Withdraw test','','2026-12-04T10:00',[$rd]);
$draftWithdraw=$requests->editable(1,$w,$rt,$withdrawRequest);
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$withdrawRequest,$draftWithdraw['expected'],bin2hex(random_bytes(16)),'Not open'),'Draft withdrew through active workflow');
$requests->activate(1,$w,$rt,$withdrawRequest,$draftWithdraw['expected'],bin2hex(random_bytes(16)));
$beforeAnswer=$requests->conversation(2,$w,$rt,$withdrawRequest,true);
$requests->reply(2,$w,$rt,$withdrawRequest,$beforeAnswer['expected'],bin2hex(random_bytes(16)),'Retain this answer',[$replyDocument]);
$currentWithdraw=$requests->conversation(1,$w,$rt,$withdrawRequest);$withdrawKey=bin2hex(random_bytes(16));$reason='<b>Not needed</b>';
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$withdrawRequest,$beforeAnswer['expected'],$withdrawKey,$reason),'Withdraw ignored new reply');
$blocked(fn()=>$requests->withdraw(1,$w,$gid,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason),'Withdraw crossed tender');
$blocked(fn()=>$requests->withdraw(1,$g,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason),'Withdraw crossed tenant');
foreach(['',str_repeat('x',1001),"Bad\x00reason"] as $badReason){try{$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$badReason);throw new RuntimeException('Invalid withdraw reason accepted');}catch(InvalidArgumentException){}}
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason),'Reader withdrew request');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_withdraw BEFORE INSERT ON tenant_tender_request_changes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic withdraw failure'");
try{$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason);throw new RuntimeException('Withdraw audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_withdraw');repairAssert($requests->conversation(1,$w,$rt,$withdrawRequest)['expected']===$currentWithdraw['expected'],'Failed withdrawal changed state/history');
$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason);
$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason);
$withdrawn=$requests->conversation(2,$w,$rt,$withdrawRequest);
repairAssert($inbox->page(2,$w,state:'withdrawn')['count']===1,'Withdrawn recipient history missing from inbox');
repairAssert($withdrawn['row']['status_code']==='withdrawn'&&$withdrawn['withdrawal']['reason']===$reason&&count($withdrawn['messages'])===1&&count($withdrawn['messages'][0]['attachments'])===1,'Withdraw destroyed evidence/reason');
repairAssert($docs->download(2,$w,$rt,$replyDocument)['bytes']==='Verified answer file','Withdraw changed attachment');
repairAssert($inbox->attention(1,$w)['items']===[]&&$inbox->attention(2,$w)['items']===[],'Withdraw left active hints');
repairAssert($history->page(1,$w,$rt,$withdrawRequest)['count']===4,'Withdraw replay duplicated history');
$blocked(fn()=>$requests->reply(2,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],bin2hex(random_bytes(16)),'Late reply'),'Withdrawn request accepted reply');
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$withdrawRequest,(int)$withdrawn['messages'][0]['id'],$currentWithdraw['expected'],bin2hex(random_bytes(16))),'Withdrawn request accepted result');
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,'Changed reason'),'Withdraw replay changed reason');
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$replyRequest,$accepted['expected'],bin2hex(random_bytes(16)),$reason),'Accepted result withdrawn');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$requests->withdraw(1,$w,$rt,$withdrawRequest,$currentWithdraw['expected'],$withdrawKey,$reason),'Withdraw replay bypassed write revocation');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders'");
echo "Tender withdrawal: scoped rights, reason validation, stale conversation, rollback, replay, preserved evidence and closed write paths passed.\n";
