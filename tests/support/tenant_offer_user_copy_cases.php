<?php
use App\Services\GraphMailTransport as SenderGraph;
use App\Services\M365ConnectionTokenService as SenderToken;
use App\Tenancy\TenantM365SenderAccess as SenderAccess;
// Runs in the guarded synthetic workflow DB, with actual copy service and intercepted Graph.
$priorMessages=SenderGraph::$messages;
$setCopy=static function(?string $value)use($pdo):void {
 $pdo->exec("DELETE FROM user_preferences WHERE user_id=1 AND preference_key='notifications.offer_mail_copy'");
 if($value!==null)$pdo->prepare("INSERT INTO user_preferences VALUES(1,'notifications.offer_mail_copy',?,NOW(),NOW())")->execute([$value]);
};
$configCopy=static function(array $values)use($pdo,$w):void{$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode($values),$w]);};
$copyRun=static function()use($pdo,$w,$senderInput,$senderDelivery):array {
 $hash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$key=bin2hex(random_bytes(16));
 $before=count(SenderGraph::$messages);$tokens=SenderToken::$calls;
 repairAssert($senderDelivery->send(1,$w,1,$hash,$key,$senderInput)==='sent','Copy changed primary success');
 $id=(int)$pdo->query('SELECT id FROM tenant_offer_deliveries ORDER BY id DESC LIMIT 1')->fetchColumn();
 return [$id,$hash,$key,array_slice(SenderGraph::$messages,$before),SenderToken::$calls-$tokens];
};
$copyProof=static function(int $id)use($pdo,$w):array {
 $s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND action_code='pdf.send.copy.result' AND request_key=?");
 $s->execute([$w,substr(hash('sha256','pdf.send.copy.result:'.$id),0,32)]);$v=$s->fetchColumn();return $v===false?[]:json_decode($v,true,512,JSON_THROW_ON_ERROR);
};
$setCopy(null);$configCopy(['offer_mail_user_copy_enabled'=>'1','offer_mail_user_copy_subject_prefix'=>'Meine Kopie: ']);
[$copyDelivery,$copyHash,$copyKey,$copyMessages,$tokenCalls]=$copyRun();
repairAssert(count($copyMessages)===2&&$senderDelivery->userCopyStatus()==='sent'&&$tokenCalls===1,'Primary plus copy did not use one OAuth preparation');
[$primaryMail,$primarySender]=$copyMessages[0];[$copyMail,$copySender]=$copyMessages[1];
repairAssert($copyMail->to==='own@example.invalid'&&$copyMail->subject==='Meine Kopie: '.$primaryMail->subject,'Copy recipient/prefix wrong');
repairAssert($copyMail->body===$primaryMail->body&&$copyMail->html===$primaryMail->html&&$copyMail->attachments===$primaryMail->attachments&&$copyMail->format===$primaryMail->format,'Copy changed content/PDF');
repairAssert($copyMail->fromEmail===$primaryMail->fromEmail&&$copyMail->replyTo===$primaryMail->replyTo&&$copyMail->tenantId===$w&&$copySender===$primarySender,'Copy lost tenant or sender binding');
repairAssert($copyMail->cc===''&&$copyMail->bcc===''&&$copyMail->recipients()===['own@example.invalid'],'Copy leaked to customer/archive recipients');
repairAssert($copyProof($copyDelivery)['status']==='sent','Copy result missing');
$count=count(SenderGraph::$messages);$calls=SenderToken::$calls;
repairAssert($senderDelivery->send(1,$w,1,$copyHash,$copyKey,$senderInput)==='sent'&&count(SenderGraph::$messages)===$count&&SenderToken::$calls===$calls,'Parent replay copied again');
$preparedCopy=['message'=>$primaryMail,'graph_sender'=>$primarySender,'sender_evidence'=>['mailbox_id'=>701,'identity_hash'=>SenderAccess::identity($primarySender)]];
$copyService=new App\Tenancy\TenantOfferUserCopy($pdo);
repairAssert($copyService->send(1,$w,1,$copyDelivery,$preparedCopy)==='sent'&&count(SenderGraph::$messages)===$count,'Direct copy replay duplicated');
foreach([[$g,1,$preparedCopy],[$w,2,$preparedCopy],[$w,1,array_replace($preparedCopy,['message'=>new App\Services\MailMessage('different@example.invalid',$primaryMail->subject,$primaryMail->body,$primaryMail->fromEmail,$primaryMail->fromName,$primaryMail->replyTo,attachments:$primaryMail->attachments,format:'pdf',tenantId:$w)])]] as [$tenantArg,$offerArg,$preparedArg]) {
 try{$copyService->send(1,$tenantArg,$offerArg,$copyDelivery,$preparedArg);throw new LogicException('Cross-boundary copy accepted');}catch(DomainException){}
}
repairAssert(count(SenderGraph::$messages)===$count,'Rejected copy contacted transport');
$setCopy('0');[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$copyProof($id)['reason']==='user_preference','Copy opt-out ignored');$setCopy(null);
$configCopy(['offer_mail_user_copy_enabled'=>'0']);[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$copyProof($id)['reason']==='tenant_setting','Tenant copy disabled ignored');$configCopy([]);
$pdo->exec("UPDATE users SET email='not-an-email' WHERE id=1");
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$copyProof($id)['reason']==='invalid_user_email','Invalid user email reached copy transport');$pdo->exec("UPDATE users SET email='own@example.invalid' WHERE id=1");
$configCopy(['offer_mail_user_copy_subject_prefix'=>"Bad\r\nHeader: "]);[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$senderDelivery->userCopyStatus()==='skipped','Invalid copy prefix reached transport');$configCopy([]);
// Opt-out changed while customer transport was running is honored by the copy.
SenderGraph::$during=static function($mail)use($setCopy):void{if($mail->to==='recipient@example.invalid')$setCopy('0');};
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$copyProof($id)['reason']==='user_preference','Concurrent opt-out ignored');SenderGraph::$during=null;$setCopy(null);
SenderGraph::$during=static function($mail)use($pdo):void{if($mail->to==='recipient@example.invalid')$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');};
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$senderDelivery->userCopyStatus()==='skipped','Revoked personal sender copied');SenderGraph::$during=null;$grant($w,701);
SenderGraph::$during=static function($mail)use($pdo):void{if($mail->to==='recipient@example.invalid')$pdo->exec("UPDATE users SET status='locked' WHERE id=1");};
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$senderDelivery->userCopyStatus()==='skipped','Locked user received copy');SenderGraph::$during=null;$pdo->exec("UPDATE users SET status='active' WHERE id=1");
// Sysadmin still needs an active own mailbox, but no tenant membership/grant.
$pdo->exec('INSERT INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===2&&$senderDelivery->userCopyStatus()==='sent','Sysadmin copy incorrectly required grant');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$grant($w,701);
// A copy transport failure cannot downgrade the accepted customer delivery or retry it.
SenderGraph::$during=static function($mail):void{if($mail->to==='own@example.invalid')throw new RuntimeException('Synthetic copy accepted/response lost');};
[$id,$hash,$key,$messages]=$copyRun();repairAssert(count($messages)===2&&$senderDelivery->userCopyStatus()==='uncertain'&&$copyProof($id)['status']==='uncertain','Ambiguous copy damaged primary status');
$count=count(SenderGraph::$messages);$senderDelivery->send(1,$w,1,$hash,$key,$senderInput);repairAssert(count(SenderGraph::$messages)===$count,'Ambiguous copy replayed');SenderGraph::$during=null;
// Failure to durably reserve the copy must not send it or downgrade the primary.
$pdo->exec("CREATE TRIGGER reject_copy_reservation BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code='pdf.send.copy' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic copy reservation failure'; END IF; END");
[$id,,,$messages]=$copyRun();$pdo->exec('DROP TRIGGER reject_copy_reservation');
repairAssert(count($messages)===1&&$senderDelivery->userCopyStatus()==='failed','Copy sent without durable reservation');
// Successful transport with failed result commit keeps its reservation; no resend on recovery.
$pdo->exec("CREATE TRIGGER reject_copy_result BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code='pdf.send.copy.result' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic copy result failure'; END IF; END");
[$id,,,$messages]=$copyRun();$pdo->exec('DROP TRIGGER reject_copy_result');
repairAssert(count($messages)===2&&$senderDelivery->userCopyStatus()==='uncertain'&&$copyProof($id)===[],'Missing copy result treated as safe resend');
$replay=['message'=>$messages[0][0],'graph_sender'=>$messages[0][1],'sender_evidence'=>['mailbox_id'=>701,'identity_hash'=>SenderAccess::identity($messages[0][1])]];
$count=count(SenderGraph::$messages);repairAssert($copyService->send(1,$w,1,$id,$replay)==='uncertain'&&count(SenderGraph::$messages)===$count,'Reserved copy resent after result failure');
// Legacy Wenzel settings are preserved when configuration binding is not activated.
$pdo->exec("UPDATE tenant_mail_configuration_binding SET is_active=0; INSERT INTO offer_settings VALUES('offer_mail_user_copy_enabled','1',1),('offer_mail_user_copy_subject_prefix','Legacy: ',1)");
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===2&&$messages[1][0]->subject==='Legacy: '.$messages[0][0]->subject,'Wenzel legacy copy settings lost');
$pdo->exec("UPDATE offer_settings SET setting_value='0' WHERE setting_key='offer_mail_user_copy_enabled'");
[$id,,,$messages]=$copyRun();repairAssert(count($messages)===1&&$copyProof($id)['reason']==='tenant_setting','Changed legacy opt-out ignored');
// Another tenant cannot inherit Wenzel's global copy prefix or opt-out.
$pdo->exec("UPDATE offer_settings SET setting_value='0' WHERE setting_key='offer_mail_user_copy_enabled'");
$pdo->beginTransaction();try{
 $method=new ReflectionMethod($copyService,'settings');$other=$method->invoke($copyService,$g);
 repairAssert($other===['enabled'=>'1','prefix'=>'Kundenmail: '],'Foreign tenant inherited legacy copy policy');
}finally{$pdo->rollBack();}
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=1');$configCopy([]);
// Existing system-sender requests use the same copy rules, no personal OAuth fallback.
$systemTransport=new class implements App\Services\MailTransport {public array $messages=[];public function send(App\Services\MailMessage $m):bool{$this->messages[]=$m;return true;}};
$systemDelivery=new App\Tenancy\TenantOfferDelivery($pdo,$root,$systemTransport,notifications:new App\Tenancy\TenantOfferSentNotification($pdo,$salesTransport),packages:$senderPackages);
$systemInput=$senderInput;unset($systemInput['sender_mailbox_id']);$hash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
repairAssert($systemDelivery->send(1,$w,1,$hash,bin2hex(random_bytes(16)),$systemInput)==='sent'&&$systemDelivery->userCopyStatus()==='sent'&&count($systemTransport->messages)===2,'System sender copy failed');
repairAssert($systemTransport->messages[1]->fromEmail===$baseSettings['from_email']&&$systemTransport->messages[1]->bcc==='','System copy lost sender or inherited archive BCC');
$secrets=(string)$pdo->query("SELECT GROUP_CONCAT(after_values) FROM tenant_offer_workflow_audit WHERE action_code LIKE 'pdf.send.copy%'")->fetchColumn();
repairAssert(!str_contains($secrets,'SYNTHETIC-')&&!str_contains($secrets,$senderBinary),'Copy audit persisted credentials/PDF bytes');
$setCopy('0');SenderGraph::$messages=$priorMessages;
echo "User copy: primary/copy independence, preferences, tenant policy, identity/role revocation, Sysadmin, identical PDF, recipient isolation, durable replay/ambiguous result, system sender and legacy settings passed.\n";
