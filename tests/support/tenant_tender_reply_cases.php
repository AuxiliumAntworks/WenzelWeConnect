<?php
$pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1)");
$replyRequest=$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),2,'Internal request','Please respond','2026-12-04T10:00',[$rd]);
$draft=$requests->editable(1,$w,$rt,$replyRequest);$activateKey=bin2hex(random_bytes(16));
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders.documents',0)");
$blocked(fn()=>$requests->activate(1,$w,$rt,$replyRequest,$draft['expected'],$activateKey),'Activation bypassed recipient document rights');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2");
$pdo->exec("CREATE TRIGGER reject_activation BEFORE INSERT ON tenant_tender_request_changes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic workflow failure'");
try{$requests->activate(1,$w,$rt,$replyRequest,$draft['expected'],$activateKey);throw new RuntimeException('Activation audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_activation');repairAssert($requests->editable(1,$w,$rt,$replyRequest)['row']['status_code']==='draft','Activation did not roll back');
$requests->activate(1,$w,$rt,$replyRequest,$draft['expected'],$activateKey);$requests->activate(1,$w,$rt,$replyRequest,$draft['expected'],$activateKey);
$blocked(fn()=>$requests->editable(1,$w,$rt,$replyRequest),'Activated request remained editable');
require __DIR__.'/tenant_tender_inbox_cases.php';
$replyDocument=$docs->store(2,$w,$rt,$re,bin2hex(random_bytes(16)),'answer.txt','request','Verified answer file');
$newReplyFiles=[['name'=>'direct-answer.txt','bytes'=>'Direct reply upload']];
$beforeFiles=glob($root.'/storage/tender_documents/'.$rt.'/*');$beforeDocuments=count($docs->listing(1,$w,$rt));
$conversation=$requests->conversation(2,$w,$rt,$replyRequest,true);$replyKey=bin2hex(random_bytes(16));
foreach([array_fill(0,11,$newReplyFiles[0]),[['name'=>'large.txt','bytes'=>str_repeat('x',20*1024*1024+1)]],[['name'=>'first.txt','bytes'=>str_repeat('x',17*1024*1024)],['name'=>'second.txt','bytes'=>str_repeat('x',17*1024*1024)]]] as $invalidUploads){
    try{$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],bin2hex(random_bytes(16)),'Invalid limits',[],$invalidUploads);throw new RuntimeException('Reply upload limits ignored');}catch(InvalidArgumentException){}
}unset($invalidUploads);
$blocked(fn()=>$requests->reply(1,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'Impersonated reply'),'Requester could impersonate recipient');
$blocked(fn()=>$requests->conversation(2,$w,$gid,$replyRequest),'Wrong tender conversation allowed');
$pdo->exec("CREATE TRIGGER reject_reply BEFORE INSERT ON tenant_tender_request_changes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reply failure'");
try{$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'Rollback answer',[$replyDocument],$newReplyFiles);throw new RuntimeException('Reply audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_reply');repairAssert(!$requests->conversation(2,$w,$rt,$replyRequest)['messages'],'Failed reply left message');
repairAssert(glob($root.'/storage/tender_documents/'.$rt.'/*')===$beforeFiles&&count($docs->listing(1,$w,$rt))===$beforeDocuments,'Failed reply left upload files/rows');
try{$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],bin2hex(random_bytes(16)),'Bad second upload',[],[...$newReplyFiles,['name'=>'bad.bin','bytes'=>str_repeat("\x00",100)]]);throw new RuntimeException('Invalid second MIME accepted');}catch(InvalidArgumentException){}
repairAssert(glob($root.'/storage/tender_documents/'.$rt.'/*')===$beforeFiles&&count($docs->listing(1,$w,$rt))===$beforeDocuments,'Second upload failure left first file/row');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders.documents',2)");
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],$newReplyFiles),'Document reader could upload in reply');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND scope_code='tenders.documents'");
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],bin2hex(random_bytes(16)),'Wrong attachment',[$second]),'Cross-tender attachment allowed');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders.documents',0)");
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],$newReplyFiles),'Reply bypassed document rights');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND scope_code='tenders.documents'");
$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],$newReplyFiles);$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],$newReplyFiles);
repairAssert(count($requests->conversation(1,$w,$rt,$replyRequest)['messages'])===1,'Reply replay duplicated');
repairAssert($inbox->attention(2,$w)['items']===[]&&$inbox->page(2,$w)['count']===1,'Answered request hint remained or inbox entry vanished');
$reviewHints=$inbox->attention(1,$w);repairAssert(count($reviewHints['items'])===1&&$reviewHints['items'][0]['attention']==='review','Creator review hint missing');
repairAssert($inbox->page(1,$w,state:'review')['count']===1&&$inbox->page(2,$w,state:'review')['count']===0&&$inbox->page(1,$g,state:'review')['count']===0,'Review list owner/tenant boundary failed');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',0)");repairAssert($inbox->attention(1,$w)['items']===[],'Review hint bypassed revoked rights');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND scope_code='tenders'");repairAssert($inbox->page(1,$w,state:'review')['count']===1,'Read-only creator could not see review');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders'");
$uploadedConversation=$requests->conversation(1,$w,$rt,$replyRequest);
repairAssert(count($uploadedConversation['messages'][0]['attachments'])===2&&count($docs->listing(1,$w,$rt))===$beforeDocuments+1,'Upload replay duplicated/lost attachment');
$newDocument=(int)$uploadedConversation['messages'][0]['attachments'][1]['document_id'];
repairAssert($docs->download(1,$w,$rt,$newDocument)['bytes']==='Direct reply upload','Direct upload bytes changed');
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],[['name'=>'direct-answer.txt','bytes'=>'Changed replay']]),'Changed uploaded bytes accepted on replay');
$blocked(fn()=>$docs->removalVersion(1,$w,$rt,$newDocument),'Direct reply upload removable');

$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],bin2hex(random_bytes(16)),'Stale answer'),'Stale reply accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders',2)");
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$conversation['expected'],$replyKey,'First answer',[$replyDocument],$newReplyFiles),'Reply replay bypassed revoked write permission');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2");
$blocked(fn()=>$docs->removalVersion(1,$w,$rt,$replyDocument),'Reply attachment removable');
$blocked(fn()=>$docs->versionContext(1,$w,$rt,$replyDocument),'Reply attachment versionable');
repairAssert($docs->download(1,$w,$rt,$replyDocument)['bytes']==='Verified answer file','Attachment bytes changed');
$resultContext=$requests->conversation(1,$w,$rt,$replyRequest);$messageId=(int)$resultContext['messages'][0]['id'];$resultKey=bin2hex(random_bytes(16));
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,999999,$resultContext['expected'],$resultKey),'Foreign response accepted');
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$conversation['expected'],$resultKey),'Stale conversation accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey),'Reader accepted result');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders'");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey),'Result accepted without attachment rights');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.documents'");
$attachmentPath=$root.'/storage/tender_documents/'.$pdo->query('SELECT storage_path FROM tender_documents WHERE id='.$replyDocument)->fetchColumn();chmod($attachmentPath,0600);file_put_contents($attachmentPath,'Corrupted answer file');
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey),'Result accepted corrupted attachment');file_put_contents($attachmentPath,'Verified answer file');chmod($attachmentPath,0440);
$pdo->exec("CREATE TRIGGER reject_result BEFORE INSERT ON tenant_tender_request_changes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic acceptance failure'");
try{$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey);throw new RuntimeException('Acceptance audit ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_result');$unchanged=$requests->conversation(1,$w,$rt,$replyRequest);repairAssert($unchanged['row']['status_code']==='internal_open'&&(int)$unchanged['messages'][0]['is_result']===0,'Acceptance rollback incomplete');
$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey);$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$resultContext['expected'],$resultKey);
repairAssert($inbox->page(2,$w)['count']===0&&$inbox->page(2,$w,'','accepted')['count']===1,'Accepted result did not leave open inbox');
repairAssert($inbox->attention(1,$w)['items']===[]&&$inbox->page(1,$w,state:'review')['count']===0,'Accepted result still awaiting review');
$accepted=$requests->conversation(1,$w,$rt,$replyRequest);repairAssert($accepted['row']['status_code']==='accepted'&&(int)$accepted['row']['accepted_message_id']===$messageId&&(int)$accepted['row']['accepted_by']===1&&(int)$accepted['messages'][0]['is_result']===1,'Result ownership missing');
$blocked(fn()=>$requests->reply(2,$w,$rt,$replyRequest,$accepted['expected'],bin2hex(random_bytes(16)),'Late reply'),'Closed request accepted reply');
$blocked(fn()=>$requests->acceptResult(1,$w,$rt,$replyRequest,$messageId,$accepted['expected'],bin2hex(random_bytes(16))),'Accepted result could be replaced');
echo "Tender result acceptance: message binding, permissions, stale conversation, audit rollback, replay and closed reply boundary passed.\n";
require __DIR__.'/tenant_tender_history_cases.php';
require __DIR__.'/tenant_tender_withdraw_cases.php';
require __DIR__.'/tenant_tender_approval_check_cases.php';
require __DIR__.'/tenant_tender_approval_cases.php';
$pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=2 AND tenant_id=$w");
echo "Internal tender requests: recipient/document revalidation, activation, assigned-only replies, conflict/replay, revocation and audit rollback passed.\n";
