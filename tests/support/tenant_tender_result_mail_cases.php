<?php
// Runs only inside the isolated socket-verified synthetic tender suite.
$mailService=new App\Tenancy\TenantTenderResultMail($pdo,$root);
$pdo->exec('CREATE TABLE user_m365_connections(id INT PRIMARY KEY,user_id INT,connection_status VARCHAR(30),granted_scopes TEXT)');
$pdo->exec('CREATE TABLE user_m365_mailboxes(id INT PRIMARY KEY,connection_id INT,mailbox_address VARCHAR(255),mailbox_type VARCHAR(30),is_enabled TINYINT,can_read TINYINT,can_read_attachments TINYINT)');
$pdo->exec("INSERT INTO user_m365_connections VALUES(1,1,'connected','Mail.Read'),(99,99,'connected','Mail.Read')");
$pdo->exec("INSERT INTO user_m365_mailboxes VALUES(1,1,'synthetic@example.invalid','personal',1,1,1),(99,99,'sysadmin@example.invalid','personal',1,1,1)");
$policy=(int)$pdo->query('SELECT tender_original_documents_required FROM users WHERE id=1')->fetchColumn();
$pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=1');
$mailTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['title'=>'Synthetic mail result']));
$mailExpected=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$mailTender));
// Exact internal-number search is combined in SQL before count and pagination.
$filtered=$mailService->choices(1,$w,'Synthetic mail result',1,'final',1,$mailTender);
repairAssert($filtered['count']===1&&array_column($filtered['rows'],'id')===[$mailTender],'Combined company/title/internal-number filter failed');
repairAssert($mailService->choices(1,$w,'',1,'final',2,$mailTender)['count']===0,'Company filter ignored for exact number');
repairAssert($mailService->choices(1,$w,'missing title',1,'final',1,$mailTender)['count']===0,'Text filter ignored for exact number');
repairAssert($mailService->choices(1,$w,'',2,'final',1,$mailTender)===['count'=>1,'rows'=>[]],'Exact number filtering happened after pagination');
repairAssert($mailService->choices(1,$g,'',1,'final',1,$mailTender)['count']===0,'Number search exposed foreign-tenant tender');
repairAssert($mailService->choices(1,$w,'%',1,'final',1,$mailTender)['count']===0,'Search wildcard was not literal');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$blocked(fn()=>$mailService->choices(1,$w,'',1,'final',1,$mailTender),'Locked account could search');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");

$source=['connection_id'=>1,'mailbox_id'=>1,'message_id'=>'synthetic-message','folder_id'=>'sentitems'];
$mime="From: synthetic@example.invalid\r\nTo: recipient@example.invalid\r\nDate: Mon, 05 Oct 2026 10:00:00 +0200\r\nSubject: Synthetic result\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nResult without attachments.";
$mail=['bytes'=>$mime,'message'=>['internetMessageId'=>'<synthetic@example.invalid>','subject'=>'Synthetic result','sentDateTime'=>'2026-10-05T08:00:00Z'],'mailbox'=>['id'=>1,'mailbox_address'=>'synthetic@example.invalid']];
$mailRequest=bin2hex(random_bytes(16));
$mailId=$mailService->persist(1,$w,$mailTender,$mailExpected,$mailRequest,$source,$mail);
repairAssert($docs->download(1,$w,$mailTender,$mailId)['bytes']===$mime,'Mail snapshot did not survive reload');
repairAssert($pdo->query('SELECT mime_type FROM tender_documents WHERE id='.$mailId)->fetchColumn()==='message/rfc822','Wrong MIME type');
repairAssert($mailService->persist(1,$w,$mailTender,$mailExpected,$mailRequest,$source,$mail)===$mailId,'Submit retry duplicated mail');
repairAssert($mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail)===$mailId,'Reopened assignment duplicated mail');
repairAssert($service->find(1,$w,$mailTender)['status_code']===$data['status_code'],'Import changed workflow status');
$changed=$mail;$changed['bytes'].=' Changed';
$blocked(fn()=>$mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$changed),'Modified mail replaced historic snapshot');
$blocked(fn()=>$mailService->persist(1,$g,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail),'Cross-tenant assignment');
$pdo->exec('UPDATE users SET tender_original_documents_required=1 WHERE id=1');
repairAssert($mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail)===$mailId,'Mail assignment incorrectly requires originals');
$pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=1');
$pdo->exec('UPDATE user_m365_mailboxes SET is_enabled=0 WHERE id=1');
$blocked(fn()=>$mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail),'Revoked mailbox accepted');
$pdo->exec('UPDATE user_m365_mailboxes SET is_enabled=1 WHERE id=1');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$blocked(fn()=>$mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail),'Locked account accepted');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',2)");
$blocked(fn()=>$mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail),'Read-only account imported mail');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders.documents'");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=99');
repairAssert($mailService->choices(99,$w,'',1,'final',1,$mailTender)['count']===1,'Sysadmin without grants could not filter');
$sysSource=['connection_id'=>99,'mailbox_id'=>99,'message_id'=>'sysadmin-message'];
$sysMail=$mail;$sysMail['mailbox']=['id'=>99,'mailbox_address'=>'sysadmin@example.invalid'];
$sysMail['bytes']="From: sysadmin@example.invalid\r\nDate: Mon, 05 Oct 2026 10:00:00 +0200\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=synthetic\r\n\r\n--synthetic\r\nContent-Type: text/plain\r\n\r\nResult\r\n--synthetic\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=result.txt\r\nContent-Transfer-Encoding: base64\r\n\r\nUmVzdWx0\r\n--synthetic--\r\n";
$sysId=$mailService->persist(99,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$sysSource,$sysMail);
repairAssert($sysId>$mailId,'Global sysadmin without tenant membership denied');
repairAssert($docs->download(99,$w,$mailTender,$sysId)['bytes']===$sysMail['bytes'],'MIME attachment was changed or omitted');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$mailService->choices(99,$w,'',1,'final',1,$mailTender),'Revoked sysadmin could filter');
$blocked(fn()=>$mailService->persist(99,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$sysSource,$sysMail),'Revoked sysadmin accepted');
$pdo->exec('UPDATE users SET tender_original_documents_required=1 WHERE id=99');
$secondMail=$mail;$secondMail['message']['internetMessageId']='<second@example.invalid>';
$beforeFiles=glob($root.'/storage/tender_documents/'.$mailTender.'/*');
$pdo->exec("CREATE TRIGGER reject_mail_log BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try{$mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$secondMail);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_mail_log');
repairAssert($beforeFiles===glob($root.'/storage/tender_documents/'.$mailTender.'/*')&&count($docs->listing(1,$w,$mailTender))===2,'Audit rollback left rows or files');
$blocked(fn()=>$mailService->persist(1,$w,$mailTender,str_repeat('0',64),bin2hex(random_bytes(16)),$source,$secondMail),'Stale tender accepted');
foreach(['approval','done','submitted','won','lost','not_offered'] as $status){
 $pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$status,$mailTender]);
 repairAssert($mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail)===$mailId,'Protected final replay duplicated or denied');
}
$pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$data['status_code'],$mailTender]);
$check=(new App\Tenancy\TenantTenderApprovalReadiness($pdo,$root))->inspect(1,$w,$mailTender);
repairAssert($check['ready']&&count($check['documents'])===2,'Mail does not count as a result document');
$zipData=$docs->groupDownload(1,$w,$mailTender,'final');$zipFile=$root.'/mail-result.zip';file_put_contents($zipFile,$zipData['bytes']);$zip=new ZipArchive();$zip->open($zipFile);
repairAssert($zip->numFiles===2&&$zip->getFromIndex(0)===$mime,'Result package lost mail bytes');$zip->close();

// Original import must work before any original exists, including when originals are mandatory.
$pdo->exec('UPDATE users SET tender_original_documents_required=1 WHERE id=1');
$originalTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['title'=>'Synthetic first original mail']));
$originalExpected=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$originalTender));
$originalKey=bin2hex(random_bytes(16));
$originalChoices=$mailService->choices(1,$w,'Synthetic first original mail',1,'original');
repairAssert(isset($originalChoices['rows'][0]['expected']),'Original selection blocked by missing original');
$finalChoices=$mailService->choices(1,$w,'Synthetic first original mail',1,'final');
repairAssert(isset($finalChoices['rows'][0]['expected']),'Final selection still requires original documents');
$originalId=$mailService->persist(1,$w,$originalTender,$originalExpected,$originalKey,$source,$mail,'original');
repairAssert($docs->download(1,$w,$originalTender,$originalId)['bytes']===$mime,'Original EML did not survive reload');
repairAssert($pdo->query('SELECT document_group FROM tender_documents WHERE id='.$originalId)->fetchColumn()==='original','Wrong original group');
(new App\Tenancy\TenantTenderRequests($pdo,$root))->requireOriginalDocuments(1,$w,$originalTender);
repairAssert($mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'original')===$originalId,'Original double assignment duplicated');
$blocked(fn()=>$mailService->persist(1,$w,$originalTender,$originalExpected,$originalKey,$source,$mail,'final'),'Request reused across groups');
$blocked(fn()=>$mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'final'),'Original/final content identity guard bypassed');
$blocked(fn()=>$mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'archive'),'Unexpected group accepted');
$blocked(fn()=>$mailService->persist(1,$g,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'original'),'Original crossed tenant');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',2)");
$blocked(fn()=>$mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'original'),'Reader imported original');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders.documents'");
foreach(['approval','done','submitted','won','lost','not_offered'] as $status){
 $pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$status,$originalTender]);
 repairAssert($mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$mail,'original')===$originalId,'Protected original replay duplicated or denied');
}
$pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$data['status_code'],$originalTender]);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$sysOriginal=$mailService->persist(99,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$sysSource,$sysMail,'original');
repairAssert($sysOriginal>$originalId,'Global sysadmin without membership cannot import original');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$mailService->persist(99,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$sysSource,$sysMail,'original'),'Locked sysadmin imported original');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$mailService->persist(99,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$sysSource,$sysMail,'original'),'Revoked sysadmin imported original');
$originalFiles=glob($root.'/storage/tender_documents/'.$originalTender.'/*');
$pdo->exec("CREATE TRIGGER reject_original_mail_log BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic original audit failure'");
try{$mailService->persist(1,$w,$originalTender,$originalExpected,bin2hex(random_bytes(16)),$source,$secondMail,'original');throw new RuntimeException('Original audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_original_mail_log');
repairAssert($originalFiles===glob($root.'/storage/tender_documents/'.$originalTender.'/*')&&count($docs->listing(1,$w,$originalTender))===2,'Original rollback left rows/files');
// Existing receipts without a group remain final; imports made before this extension stay idempotent.
$pdo->prepare("UPDATE tender_activity_log SET metadata_json=JSON_REMOVE(metadata_json,'$.group') WHERE tender_id=? AND event_type='result_mail.assigned'")->execute([$mailTender]);
$pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=1');
repairAssert($mailService->persist(1,$w,$mailTender,$mailExpected,bin2hex(random_bytes(16)),$source,$mail)===$mailId,'Legacy final receipt no longer recognized');
echo "Mail document groups: first original with mandatory policy, group-bound replay, unchanged distinct-content guard, original rights/status isolation and old final receipts passed.\n";
$pdo->exec('UPDATE users SET tender_original_documents_required='.$policy.' WHERE id=1');
echo "Tender result mail: MIME roundtrip, ZIP, no-attachment mail, replay, rights/revocation, sysadmin, tenant isolation, protected states and atomic audit rollback passed.\n";

// Explicitly authorized supplemental imports retain workflow and package identity.
$pdo->exec('UPDATE users SET tender_original_documents_required=1 WHERE id=1');
$suppTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['title'=>'Supplemental mail without originals']));
$suppExpected=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$suppTender));
$withoutOriginal=$mailService->persist(1,$w,$suppTender,$suppExpected,bin2hex(random_bytes(16)),$source,$mail,'final');
repairAssert($docs->download(1,$w,$suppTender,$withoutOriginal)['bytes']===$mime,'New final mail without originals not saved');
$blocked(fn()=>(new App\Tenancy\TenantTenderRequests($pdo,$root))->requireOriginalDocuments(1,$w,$suppTender),'Mail assignment disabled original policy for other workflows');
foreach(['approval','done','submitted','won','lost','not_offered'] as $status){
 $pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$status,$suppTender]);
 $before=$service->find(1,$w,$suppTender);$version=App\Tenancy\TenantTenderWorkspace::version($before);
 foreach(['final','original'] as $group){
  $extra=$mail;$extra['message']['internetMessageId']='<'.$status.'-'.$group.'@example.invalid>';$extra['bytes'].=' '.$status.' '.$group;
  $choice=$mailService->choices(1,$w,'Supplemental mail without originals',1,$group);
  repairAssert(isset($choice['rows'][0]['expected']),'Protected choice missing: '.$status.' '.$group);
  $extraId=$mailService->persist(1,$w,$suppTender,$version,bin2hex(random_bytes(16)),$source,$extra,$group);
  repairAssert($docs->download(1,$w,$suppTender,$extraId)['bytes']===$extra['bytes'],'Supplement bytes lost');
  repairAssert($service->find(1,$w,$suppTender)===$before,'Supplement changed parent/status');
  repairAssert(count($docs->listing(1,$w,$suppTender,false))===1,'Supplement entered workflow list');
  $receipt=json_decode($pdo->query('SELECT metadata_json FROM tender_activity_log WHERE tender_id='.$suppTender.' ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
  repairAssert($receipt['supplemental']===true&&$receipt['document_id']===$extraId,'Supplement classification missing');
 }
 $blocked(fn()=>$docs->store(1,$w,$suppTender,$version,bin2hex(random_bytes(16)),'ordinary.txt','final','Ordinary overwrite'),'Ordinary protected upload allowed');
}
$protectedVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$suppTender));
$blocked(fn()=>$mailService->persist(1,$w,$suppTender,str_repeat('0',64),bin2hex(random_bytes(16)),$source,$secondMail),'Stale protected append accepted');
$protectedCount=count($docs->listing(1,$w,$suppTender));$protectedFiles=glob($root.'/storage/tender_documents/'.$suppTender.'/*');
$pdo->exec("CREATE TRIGGER reject_supplement BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic supplemental failure'");
try{$mailService->persist(1,$w,$suppTender,$protectedVersion,bin2hex(random_bytes(16)),$source,$secondMail);throw new RuntimeException('Supplement audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_supplement');
repairAssert(count($docs->listing(1,$w,$suppTender))===$protectedCount&&glob($root.'/storage/tender_documents/'.$suppTender.'/*')===$protectedFiles,'Supplement rollback left file, note or unclassified document');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$protectedSys=$mailService->persist(99,$w,$suppTender,$protectedVersion,bin2hex(random_bytes(16)),$sysSource,$sysMail,'final');
repairAssert($protectedSys>0&&count($docs->listing(99,$w,$suppTender,false))===1,'Global sysadmin supplemental import failed');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$mailService->persist(99,$w,$suppTender,$protectedVersion,bin2hex(random_bytes(16)),$sysSource,$sysMail),'Locked sysadmin supplemental replay allowed');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$mailService->persist(99,$w,$suppTender,$protectedVersion,bin2hex(random_bytes(16)),$sysSource,$sysMail),'Revoked sysadmin supplemental replay allowed');
$pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=1');
$packageTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['title'=>'Protected mail package']));
$packageVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$packageTender));
$packageDoc=$docs->store(1,$w,$packageTender,$packageVersion,bin2hex(random_bytes(16)),'reviewed.txt','final','Unchanged reviewed bytes');
$suppApproval=new App\Tenancy\TenantTenderApproval($pdo,$root);
$suppRound=$suppApproval->request(1,$w,$packageTender,$suppApproval->version(1,$w,$packageTender),bin2hex(random_bytes(16)),'any',[1]);
$roundBefore=$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$suppRound)->fetch(PDO::FETCH_ASSOC);
$approvalVersion=$suppApproval->version(1,$w,$packageTender);
$packageParent=$service->find(1,$w,$packageTender);$packageVersion=App\Tenancy\TenantTenderWorkspace::version($packageParent);
foreach(['final','original'] as $group){
 $extra=$mail;$extra['message']['internetMessageId']='<pending-'.$group.'@example.invalid>';
 $pendingIds[$group]=$mailService->persist(1,$w,$packageTender,$packageVersion,bin2hex(random_bytes(16)),$source,$extra,$group);
}
repairAssert($suppApproval->version(1,$w,$packageTender)===$approvalVersion,'Pending form invalidated by supplement');
repairAssert($pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$suppRound)->fetch(PDO::FETCH_ASSOC)===$roundBefore,'Stored approval changed');
repairAssert($suppApproval->decide(1,$w,$packageTender,$suppRound,$approvalVersion,bin2hex(random_bytes(16)),'approved','')==='approved','Supplement invalidated pending approval');
$packageBefore=$suppApproval->approvedDownload(1,$w,$packageTender,$suppRound);
$extra=$mail;$extra['message']['internetMessageId']='<approved-extra@example.invalid>';
$approvedExtra=$mailService->persist(1,$w,$packageTender,$packageVersion,bin2hex(random_bytes(16)),$source,$extra,'final');
$packageAfter=$suppApproval->approvedDownload(1,$w,$packageTender,$suppRound);
$verifyPackage=static function(array $file)use($root,$packageDoc):void{
 $path=$root.'/supplement-check.zip';file_put_contents($path,$file['bytes']);$z=new ZipArchive();$z->open($path);
 repairAssert($z->numFiles===1&&$z->getFromName($packageDoc.'_reviewed.txt')==='Unchanged reviewed bytes','Supplement changed approved package entries or bytes');$z->close();
};
$verifyPackage($packageBefore);$verifyPackage($packageAfter);
$blocked(fn()=>$suppApproval->packageDownload(1,$w,$packageTender,$suppRound,[$approvedExtra]),'Supplement selectable for protected package');
repairAssert(count($docs->listing(1,$w,$packageTender))===4,'Supplement hidden from document list');
// Post-submission records and customer-link package bytes remain exactly unchanged.
$public=new App\Tenancy\TenantTenderPublicLink($pdo,$root);
$link=$public->create(1,$w,$packageTender,$suppRound,$suppApproval->version(1,$w,$packageTender),bin2hex(random_bytes(16)),1,7);
$linkBefore=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE id='.$link['id'])->fetch(PDO::FETCH_ASSOC);
$publicBefore=$public->publicAccess($link['id'],$link['token'],'download','weconnect.wenzel-logistics.com');
$pdo->prepare("UPDATE tenders SET status_code='submitted' WHERE id=?")->execute([$packageTender]);
$extra['message']['internetMessageId']='<submitted-extra@example.invalid>';
$mailService->persist(1,$w,$packageTender,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$packageTender)),bin2hex(random_bytes(16)),$source,$extra,'final');
repairAssert($pdo->query('SELECT * FROM tenant_tender_public_links WHERE id='.$link['id'])->fetch(PDO::FETCH_ASSOC)===$linkBefore,'Existing customer link changed');
repairAssert($public->publicAccess($link['id'],$link['token'],'download','weconnect.wenzel-logistics.com')===$publicBefore,'Existing public package changed');
$verifyPackage($suppApproval->approvedDownload(1,$w,$packageTender,$suppRound));
$pdo->exec('UPDATE users SET tender_original_documents_required='.$policy.' WHERE id=1');
echo "Supplemental mail: missing originals, all protected statuses, live rights, unchanged pending approval, original/final additions, exact approved entries, customer link identity and ordinary upload locks passed.\n";
