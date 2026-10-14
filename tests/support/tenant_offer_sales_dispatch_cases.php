<?php
use App\Tenancy\{TenantOfferSalesNoticeQueue,TenantOfferSalesNoticeDispatch,TenantOfferDelivery,TenantOfferMailReadSnapshot,TenantOfferMailHistory};
use App\Services\{MailMessage,MailTransport};
$oldOutbox=$pdo->query('SELECT * FROM tenant_offer_sent_notifications ORDER BY id')->fetchAll();
$pdo->exec("INSERT INTO user_preferences(user_id,preference_key,preference_value) VALUES(1,'notifications.offer_mail_copy','0') ON DUPLICATE KEY UPDATE preference_value='0'");
foreach([[1901,'Kontoinhaberloser Vertrieb','sales-one@example.invalid'],[1902,'Bereits informiert','sales-cc@example.invalid'],[1903,'Adresse fehlt','']]as[$id,$name,$email]){
 $pdo->prepare('INSERT INTO wenzel_contacts(id,name,email,is_active,sort_order) VALUES(?,?,?,1,?)')->execute([$id,$name,$email,$id]);
 $pdo->prepare('INSERT INTO tenant_internal_contacts VALUES(?,?)')->execute([$w,$id]);
 $pdo->prepare("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(1,?,'sales')")->execute([$id]);
}
$salesTransport=new class implements MailTransport{
 public array $messages=[];public bool $failPdf=false;public bool $failNotice=false;public ?Closure $onSend=null;
 public function send(MailMessage $message):bool{$this->messages[]=$message;if($this->onSend)($this->onSend)($message);
  if(($message->format==='pdf'&&$this->failPdf)||($message->format==='text'&&$this->failNotice))throw new RuntimeException('SYNTHETIC ambiguous transport');return true;}
};
$salesDelivery=new TenantOfferDelivery($pdo,$dispatchRoot,$salesTransport,new App\Tenancy\TenantOfferSentNotification($pdo,$followTransport),packages:$dispatchPackage);
$salesQueue=new TenantOfferSalesNoticeQueue($pdo);$salesDispatcher=new TenantOfferSalesNoticeDispatch($pdo,$salesTransport);
$salesInput=['to'=>'customer@example.invalid','subject'=>'Original customer subject','body'=>'<p>Original {offer.number}</p>','cc_email'=>'SALES-CC@example.invalid','bcc_email'=>'archive-original@example.invalid','reply_to_email'=>'original-reply@example.invalid'];
$salesSend=static function(array $mail=[],int $actor=1)use($pdo,$w,$resetDispatch,$version,$salesInput,$salesDelivery):array{
 $resetDispatch();$key=bin2hex(random_bytes(16));$hash=$version();$input=array_replace($salesInput,$mail);
 $status=$salesDelivery->sendComposed($actor,$w,1,$hash,$key,$input);
 $s=$pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=?');$s->execute([$w,$key]);return [(int)$s->fetchColumn(),$status,$key,$hash,$input];
};
$noticeMessages=static fn():array=>array_values(array_filter($salesTransport->messages,fn($m)=>$m->format==='text'));
$before=count($salesTransport->messages);[$id,$status,$key,$hash,$mail]=$salesSend();
repairAssert($status==='sent'&&$salesDelivery->followUpStatus()==='sent'&&count($salesTransport->messages)===$before+2,'Customer/one accountless notice delivery failed');
$result=$salesQueue->result($w,1,$id);repairAssert($result['result']===['assigned'=>3,'sent'=>1,'failed'=>0,'already_informed'=>1,'missing_email'=>1],'Stored counters changed');
$primary=$salesTransport->messages[$before];$notice=$salesTransport->messages[$before+1];
repairAssert($notice->to==='sales-one@example.invalid'&&$notice->fromEmail===$primary->fromEmail&&$notice->fromName===$primary->fromName&&$notice->replyTo===$primary->replyTo&&$notice->cc===''&&$notice->bcc===''&&$notice->attachments===[],'Notice envelope changed');
$batch=$salesQueue->load($w,1,$id);repairAssert($batch['progress'][0]['status']==='sent'&&!str_contains($batch['plan_json'],'SYNTHETIC-LOCAL-TOKEN'),'Stored plan status/credential leak');
repairAssert($salesDelivery->sendComposed(1,$w,1,$hash,$key,$mail)==='sent'&&count($salesTransport->messages)===$before+2,'Customer replay duplicated notice');
repairAssert($salesDispatcher->dispatchDelivery($w,1,$id)==='sent'&&count($salesTransport->messages)===$before+2,'Dispatcher replay duplicated notice');
repairAssert($salesDispatcher->dispatchDelivery($g,1,$id)==='missing','Foreign tenant found plan');
// Sender/body history reads the frozen record; it does not reconstruct from current settings.
$historyRows=TenantOfferMailReadSnapshot::run($pdo,1,$w,1,'pdf.send',fn()=>(new TenantOfferMailHistory($pdo))->inSnapshot(1,$w,1));
$historyNotices=array_values(array_filter($historyRows,fn($r)=>$r['source']==='tenant_sales'&&(int)$r['id']===$id));
repairAssert(count($historyNotices)===1&&$historyNotices[0]['status']==='sent'&&$historyNotices[0]['from_email']===$primary->fromEmail&&$historyNotices[0]['reply_to_email']===$primary->replyTo,'Stored notice history missing');
// A second dispatcher arriving during transport sees the committed claim and never resends.
$otherTransport=new class implements MailTransport{public int $calls=0;public function send(MailMessage $message):bool{$this->calls++;return true;}};
$salesTransport->onSend=static function(MailMessage $m)use($pdo,$other,$w,$otherTransport):void{
 if($m->format!=='text')return;$current=(int)$pdo->query('SELECT MAX(delivery_id) FROM tenant_offer_sales_notice_batches')->fetchColumn();
 (new TenantOfferSalesNoticeDispatch($other,$otherTransport))->dispatchDelivery($w,1,$current);
};
$salesSend();$salesTransport->onSend=null;repairAssert($otherTransport->calls===0,'Concurrent claim delivered twice');
// Stage accepts only the exact prepared parent; no caller may replace recipients or sender evidence.
$salesTransport->onSend=static function(MailMessage $m)use($pdo,$w,$salesQueue):void{
 if($m->format!=='pdf')return;
 $current=(int)$pdo->query('SELECT MAX(delivery_id) FROM tenant_offer_sales_notice_batches')->fetchColumn();$b=$salesQueue->load($w,1,$current);
 $bad=new MailMessage('forged@example.invalid',$m->subject,$m->body,$m->fromEmail,$m->fromName,$m->replyTo,$m->cc,$m->bcc,$m->html,$m->attachments,$m->format,$m->tenantId);
 try{$salesQueue->stage(1,$w,1,$current,$b['plan']['content_hash'],['message'=>$bad],$b['plan']['source']['profile_hash']);throw new RuntimeException('Forged parent accepted');}catch(App\Tenancy\PermissionConflict){}
 $same=['message'=>$m];$before=$b['plan_sha256'];$salesQueue->stage(1,$w,1,$current,$b['plan']['content_hash'],$same,$b['plan']['source']['profile_hash']);repairAssert($salesQueue->load($w,1,$current)['plan_sha256']===$before,'Repeated staging rewrote historical plan');
};
$salesSend();$salesTransport->onSend=null;
// Recipient preference is rechecked after the customer mail, without a membership requirement.
$pdo->exec("INSERT INTO users(id,status,name,email,wenzel_contact_id) VALUES(1901,'active','Preference user','different@example.invalid',1901)");
$salesTransport->onSend=static function(MailMessage $m)use($pdo):void{if($m->format==='pdf')$pdo->exec("INSERT INTO user_preferences(user_id,preference_key,preference_value) VALUES(1901,'notifications.offer_sent','0') ON DUPLICATE KEY UPDATE preference_value='0'");};
[$id,$status]=$salesSend();$salesTransport->onSend=null;
repairAssert($status==='sent'&&$salesQueue->result($w,1,$id)['result']['disabled']===1&&$salesQueue->load($w,1,$id)['progress'][0]['status']==='skipped','Live preference ignored');
$pdo->exec('DELETE FROM user_preferences WHERE user_id=1901');$pdo->exec('DELETE FROM users WHERE id=1901');
// Ambiguous notice leaves customer delivery confirmed and prevents any automatic retry.
$salesTransport->failNotice=true;[$id,$status]=$salesSend();$salesTransport->failNotice=false;$count=count($noticeMessages());
repairAssert($status==='sent'&&$salesDelivery->followUpStatus()==='uncertain','Notice failure changed customer outcome');
$salesDispatcher->dispatchDelivery($w,1,$id);$salesDispatcher->dispatchPending();repairAssert(count($noticeMessages())===$count,'Uncertain notice automatically retried');
// A pre-transport claim failure leaves pending work resumable, with the frozen original message.
$salesTransport->onSend=static function(MailMessage $m)use($pdo):void{if($m->format==='pdf')$pdo->exec("CREATE TRIGGER reject_sales_claim BEFORE UPDATE ON tenant_offer_sales_notice_batches FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic claim failure'");};
try{[$pendingId,$pendingStatus]=$salesSend();}finally{$salesTransport->onSend=null;$pdo->exec('DROP TRIGGER IF EXISTS reject_sales_claim');}
$pendingBefore=count($noticeMessages());$pendingBatch=$salesQueue->load($w,1,$pendingId);
repairAssert($pendingStatus==='sent'&&$pendingBatch['progress'][0]['status']==='pending','Claim failure lost resumable work');
$salesDispatcher->dispatchPending();repairAssert(count($noticeMessages())===$pendingBefore+1&&end($salesTransport->messages)->body===$pendingBatch['plan']['messages'][0]['message']['body'],'Pending recovery changed message or failed');
$salesDispatcher->dispatchPending();repairAssert(count($noticeMessages())===$pendingBefore+1,'Pending recovery repeated message');
// Failure recording an accepted notification keeps its durable claim; no second external attempt.
$salesTransport->onSend=static function(MailMessage $m)use($pdo):void{if($m->format==='text')$pdo->exec("CREATE TRIGGER reject_sales_result BEFORE UPDATE ON tenant_offer_sales_notice_batches FOR EACH ROW BEGIN IF NEW.progress_json LIKE '%\"status\":\"sent\"%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result failure'; END IF; END");};
try{[$id,$status]=$salesSend();}finally{$salesTransport->onSend=null;$pdo->exec('DROP TRIGGER IF EXISTS reject_sales_result');}
$count=count($noticeMessages());repairAssert($status==='sent'&&$salesQueue->result($w,1,$id)['status']==='uncertain','Result failure lost uncertainty');$salesDispatcher->dispatchDelivery($w,1,$id);repairAssert(count($noticeMessages())===$count,'Result failure retried');
// Fresh post-claim checks cover committed revocation, including the global Sysadmin account/role.
$revokeSales=static function(Closure $change,Closure $restore,array $input=[])use($pdo,$other,$w,$salesSend,$noticeMessages,$salesQueue):void{
 $before=count($noticeMessages());$minimum=(int)$pdo->query('SELECT COALESCE(MAX(delivery_id),0) FROM tenant_offer_sales_notice_batches')->fetchColumn();
 $pdo->afterCommit=static function()use($pdo,$change,$minimum):bool{
  $row=$pdo->query('SELECT progress_json FROM tenant_offer_sales_notice_batches WHERE delivery_id>'. $minimum .' ORDER BY delivery_id DESC LIMIT 1')->fetchColumn();
  if(!$row||!str_contains($row,'"status":"sending"'))return false;$change();return true;
 };
 try{[$id,$status]=$salesSend($input);repairAssert($status==='sent'&&count($noticeMessages())===$before&&$salesQueue->load($w,1,$id)['progress'][0]['status']==='blocked','Post-claim revocation bypass');}
 finally{$pdo->afterCommit=null;$restore();}
};
$revokeSales(fn()=>$other->exec("UPDATE users SET status='locked' WHERE id=1"),fn()=>$other->exec("UPDATE users SET status='active' WHERE id=1"));
$revokeSales(fn()=>$other->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=1901"),fn()=>$other->exec("INSERT INTO tenant_internal_contacts VALUES($w,1901)"));
$revokeSales(fn()=>$other->exec("UPDATE wenzel_contacts SET email='changed@example.invalid' WHERE id=1901"),fn()=>$other->exec("UPDATE wenzel_contacts SET email='sales-one@example.invalid' WHERE id=1901"));
$revokeSales(fn()=>$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=801'),fn()=>$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE mailbox_id=801'),['sender_mailbox_id'=>'801']);
// Only the secondary notice contains a customer link; its disclosure right is rechecked at its own boundary.
$noticeTemplateBefore=App\Services\TenantMailTemplateStore::set($pdo,$w)['values'];
$saveTemplates($w,['offer_sales_sent_notice_body'=>'Kundenbetreuer {offer.portal_url}']+$noticeTemplateBefore);
try{$revokeSales(fn()=>$deny('customer_link.open'),fn()=>$restore('customer_link.open'));}
finally{$saveTemplates($w,$noticeTemplateBefore);}
// Personal sender is retained and no access token enters the durable plan.
[$id,$status]=$salesSend(['sender_mailbox_id'=>'801']);$plan=$salesQueue->load($w,1,$id);
repairAssert($status==='sent'&&$plan['plan']['source']['sender']['mailbox_id']===801&&!str_contains($plan['plan_json'],'SYNTHETIC-LOCAL-TOKEN'),'Personal sender evidence lost or token persisted');
repairAssert(end($salesTransport->messages)->fromEmail==='personal@example.invalid','Personal sender replaced by system');
$pdo->exec('INSERT INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=801');$deny('pdf.send');
try{
 [$id,$status]=$salesSend(['sender_mailbox_id'=>'801']);repairAssert($status==='sent'&&$salesQueue->result($w,1,$id)['status']==='sent','Sysadmin requires grant/membership');
 $revokeSales(fn()=>$other->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90'),fn()=>$other->exec('INSERT INTO user_roles VALUES(1,90)'),['sender_mailbox_id'=>'801']);
}finally{$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE mailbox_id=801');$restore('pdf.send');}
// Customer ambiguity blocks notification. Later confirmation uses the saved recipients and bodies.
$salesTransport->failPdf=true;$before=count($noticeMessages());[$id,$status]=$salesSend();$salesTransport->failPdf=false;
repairAssert($status==='uncertain'&&$salesDispatcher->dispatchDelivery($w,1,$id)==='waiting'&&count($noticeMessages())===$before,'Notice before confirmed customer mail');
$frozen=$salesQueue->load($w,1,$id)['plan']['messages'][0]['message']['body'];
$pdo->afterCommit=static function()use($pdo,$other,$id,$w):bool{
 $s=$pdo->prepare('SELECT status FROM tenant_offer_deliveries WHERE id=?');$s->execute([$id]);if($s->fetchColumn()!=='sent')return false;
 $other->exec("INSERT INTO wenzel_contacts(id,name,email,is_active,sort_order) VALUES(1904,'Später zugeordnet','later@example.invalid',1,1904);INSERT INTO tenant_internal_contacts VALUES($w,1904);INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(1,1904,'sales')");return true;
};
try{repairAssert($salesDelivery->reconcile(1,$w,1,$id,'confirmed_sent','Synthetischer Transportnachweis',bin2hex(random_bytes(16)))==='sent','Customer reconciliation failed');}finally{$pdo->afterCommit=null;}
repairAssert(count($noticeMessages())===$before+1&&end($salesTransport->messages)->body===$frozen,'Reconciliation reinterpreted historical plan');
$salesDispatcher->dispatchDelivery($w,1,$id);repairAssert(count($noticeMessages())===$before+1,'Reconciled notice duplicated');
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=1 AND contact_id=1904");
// Known customer failure never releases the saved plan.
$salesTransport->failPdf=true;[$id,$status]=$salesSend();$salesTransport->failPdf=false;$before=count($noticeMessages());
$salesDelivery->reconcile(1,$w,1,$id,'confirmed_failed','Synthetisch keine Annahme',bin2hex(random_bytes(16)));$salesDispatcher->dispatchDelivery($w,1,$id);repairAssert(count($noticeMessages())===$before,'Failed customer mail triggered notices');
// Storage outage affects only the secondary information, never rewrites a confirmed customer outcome.
$pdo->exec('RENAME TABLE tenant_offer_sales_notice_batches TO saved_sales_notice_batches');
try{[$id,$status]=$salesSend();repairAssert($status==='sent'&&$salesDelivery->followUpStatus()==='failed','Notice storage outage aborted customer workflow');}
finally{$pdo->exec('RENAME TABLE saved_sales_notice_batches TO tenant_offer_sales_notice_batches');}
repairAssert($salesQueue->load($w,1,$id)===null,'Missing historical plan reconstructed');
// Repeat the additive migration after data exists; old and new evidence remain byte-for-byte intact.
$rows=$pdo->query('SELECT * FROM tenant_offer_sales_notice_batches ORDER BY delivery_id')->fetchAll();
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/393_offer_sales_notice_batches.sql'))as$sql)$pdo->exec($sql);
repairAssert($rows===$pdo->query('SELECT * FROM tenant_offer_sales_notice_batches ORDER BY delivery_id')->fetchAll(),'Repeated migration changed evidence');
repairAssert($oldOutbox===$pdo->query('SELECT * FROM tenant_offer_sent_notifications ORDER BY id')->fetchAll(),'Historical user notifications modified');
$migrationRunner=new App\Database\MigrationRunner($pdo,dirname(__DIR__,2).'/_database/migrations');$migrationNames=['393_offer_sales_notice_batches.sql'];
$beforePreview=$databaseState();$preview=$migrationRunner->migrateSelected($migrationNames,true);repairAssert(count($preview)===1&&$databaseState()===$beforePreview,'Selected schema preview wrote or included other migrations');
$applied=$migrationRunner->migrateSelected($migrationNames);repairAssert(count($applied)===1&&$migrationRunner->migrateSelected($migrationNames)===[],'Selected migration not recorded/idempotent');
repairAssert($rows===$pdo->query('SELECT * FROM tenant_offer_sales_notice_batches ORDER BY delivery_id')->fetchAll(),'Selected runner altered historical batch data');

$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=1 AND contact_id BETWEEN 1901 AND 1904");
repairAssert(!$pdo->inTransaction(),'Notice dispatch leaked transaction');
echo "Contact notice dispatch: actual composed customer PDF -> frozen contact queue -> original sender -> claim/transport/result/history; replay and concurrent claim, preferences, uncertain transport/result failures, committed revocation, personal sender/Sysadmin, reconciliation, historical retention, schema outage isolation and repeated migration passed.\n";
