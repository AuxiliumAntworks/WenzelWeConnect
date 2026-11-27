<?php
use App\Tenancy\{TenantOfferDelivery,TenantOfferCustomerPackage,TenantOfferContentSnapshot,TenantOfferSentNotification,TenantOfferArchive,TenantM365SenderAccess,TenantOfferDispatchGuard,PermissionConflict};
use App\Services\{MailTransport,MailMessage,M365ConnectionTokenService};

foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/393_offer_sales_notice_batches.sql'))as$sql)$pdo->exec($sql);

$dispatchRoot=sys_get_temp_dir().'/tenant-dispatch-'.bin2hex(random_bytes(8));mkdir($dispatchRoot,0700);
$dispatchTransport=new class implements MailTransport {
 public array $messages=[];public bool $fail=false;public ?Closure $during=null;
 public function send(MailMessage $message):bool{$this->messages[]=$message;if($this->during)($this->during)();if($this->fail)throw new RuntimeException('SYNTHETIC ambiguous acceptance');return true;}
};
$followTransport=new class implements MailTransport {public array $messages=[];public function send(MailMessage $message):bool{$this->messages[]=$message;return true;}};
$dispatchPdf="%PDF-1.7\nSYNTHETIC final mail/PDF binding\n%%EOF\n";$duringDispatchPdf=null;
$dispatchPackage=new TenantOfferCustomerPackage($pdo,$dispatchRoot,static function(int $a,int $t,int $o)use($pdo,$dispatchPdf,&$duringDispatchPdf):array{
 if($duringDispatchPdf)$duringDispatchPdf();return ['binary'=>$dispatchPdf,'content_hash'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($t,$o)];
});
$dispatch=new TenantOfferDelivery($pdo,$dispatchRoot,$dispatchTransport,new TenantOfferSentNotification($pdo,$followTransport),packages:$dispatchPackage);
$resetDispatch=static function()use($pdo):void{
 $pdo->exec("UPDATE offers SET status='draft',approval_status='not_requested',sent_at=NULL WHERE id=1");
 $pdo->exec('UPDATE users SET offer_approval_required=0 WHERE id=1');
 $pdo->exec("UPDATE tenant_offer_deliveries SET status='failed' WHERE offer_id=1 AND status IN ('sending','uncertain')");
};
$input=['to'=>'recipient@example.invalid','subject'=>'  Bearbeiteter Betreff {offer.number}  ','body'=>'<h2>Individuell</h2><p>{customer.name}: {offer.number}</p><p>{offer.portal_url}</p>','cc_email'=>'copy@example.invalid','bcc_email'=>'hidden@example.invalid','reply_to_email'=>'reply@example.invalid'];
$version=static fn():string=>(new TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$dispatchCount=static fn():int=>count($dispatchTransport->messages);
$dispatchFailure=static function(string $label,Closure $change,Closure $restore,array $mail)use($pdo,$other,$w,$dispatch,$resetDispatch,$version,$dispatchCount):void{
 $resetDispatch();$key=bin2hex(random_bytes(16));$expected=$version();$before=$dispatchCount();
 $pdo->afterCommit=static function()use($pdo,$w,$key,$change):bool{
  $s=$pdo->prepare("SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? AND status='sending'");$s->execute([$w,$key]);
  if(!$s->fetchColumn())return false;$change();return true;
 };
 try{
  repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='failed','Guard did not block: '.$label);
  repairAssert($dispatchCount()===$before,'Transport reached: '.$label);
  repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='draft','Blocked send changed offer status: '.$label);
  $s=$pdo->prepare('SELECT status FROM tenant_offer_deliveries WHERE request_key=?');$s->execute([$key]);repairAssert($s->fetchColumn()==='failed','Known no-send outcome uncertain: '.$label);
 }finally{$pdo->afterCommit=null;$restore();}
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='failed'&&$dispatchCount()===$before,'Blocked request replay resent: '.$label);
};
try{
 $resetDispatch();$expected=$version();$key=bin2hex(random_bytes(16));
 $expectedMail=(new App\Tenancy\TenantOfferMailHtml($pdo))->submitted(1,$w,1,'pdf',$input);
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$input)==='sent','Composed delivery failed');
 $sent=$dispatchTransport->messages[0];repairAssert($sent->html&&$sent->body===$expectedMail['body']&&$sent->subject===trim($input['subject']),'Composed message changed before transport');
 repairAssert($sent->attachments[0]['content']===$dispatchPdf&&$sent->attachments[0]['name']==='ANGEBOT-OWN-CREATOR.pdf','PDF bytes/name changed');
 repairAssert($sent->to===$input['to']&&$sent->cc===$input['cc_email']&&$sent->bcc===$input['bcc_email']&&$sent->replyTo===$input['reply_to_email'],'Envelope changed');
 $s=$pdo->prepare('SELECT id,document_id FROM tenant_offer_deliveries WHERE request_key=?');$s->execute([$key]);$proof=$s->fetch();
 $pdo->beginTransaction();try{repairAssert((new TenantOfferArchive($pdo,$dispatchRoot))->forWorkflow(1,$w,1,(int)$proof['document_id'],'pdf.send')===$dispatchPdf,'Sent archive differs');}finally{$pdo->rollBack();}
 $s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE action_code='pdf.send.prepared' AND request_key=?");$s->execute([substr(hash('sha256','pdf.send.prepared:'.$key),0,32)]);$stored=json_decode($s->fetchColumn(),true);
 repairAssert($stored['message_sha256']===TenantOfferDispatchGuard::messageHash($sent)&&!str_contains(json_encode($stored),'Individuell'),'Message proof incorrect or raw body persisted');
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$input)==='sent'&&$dispatchCount()===1,'Composed replay resent');
 foreach(['body','to','cc_email','bcc_email','reply_to_email']as$field){$different=$input;$different[$field]='changed@example.invalid';try{$dispatch->sendComposed(1,$w,1,$expected,$key,$different);throw new RuntimeException('Changed request accepted');}catch(PermissionConflict){}}
 try{$dispatch->send(1,$w,1,$expected,$key,$input);throw new RuntimeException('Plain path reused composed request');}catch(PermissionConflict){}

 $dispatchFailure('account',fn()=>$other->exec("UPDATE users SET status='locked' WHERE id=1"),fn()=>$other->exec("UPDATE users SET status='active' WHERE id=1"),$input);
 $dispatchFailure('membership',fn()=>$other->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w"),fn()=>$other->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"),$input);
 foreach(['pdf.send','customer_link.open']as$action)$dispatchFailure($action,fn()=>$deny($action),fn()=>$restore($action),$input);
 $dispatchFailure('link registry',fn()=>$other->exec('UPDATE tenant_offer_public_links SET is_enabled=0'),fn()=>$other->exec('UPDATE tenant_offer_public_links SET is_enabled=1'),$input);
 $dispatchFailure('workspace release',fn()=>$other->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w"),fn()=>$other->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w"),$input);
 $dispatchFailure('approval exemption',fn()=>$other->exec('UPDATE users SET offer_approval_required=1 WHERE id=1'),fn()=>$other->exec('UPDATE users SET offer_approval_required=0 WHERE id=1'),$input);
 $oldTitle=$pdo->query('SELECT title FROM offers WHERE id=1')->fetchColumn();
 $dispatchFailure('offer content',fn()=>$other->exec("UPDATE offers SET title='CONCURRENT CHANGE' WHERE id=1"),fn()=>$other->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$oldTitle]),$input);
 $s=$pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$w]);$originalProfile=$s->fetchColumn();$disabled=json_decode($originalProfile,true);$disabled['transport']='disabled';
 $dispatchFailure('transport settings',fn()=>$other->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled),$w]),fn()=>$other->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([$originalProfile,$w]),$input);
 $dispatchFailure('message proof',fn()=>$other->exec("UPDATE tenant_offer_workflow_audit SET after_values='{}' WHERE action_code='pdf.send.prepared' ORDER BY id DESC LIMIT 1"),static fn()=>null,$input);

 // PDF rendering occurs before composition: reject the stale opened offer without a delivery attempt.
 $resetDispatch();$old=$version();$duringDispatchPdf=fn()=>$other->exec("UPDATE offers SET title='CHANGED DURING PDF' WHERE id=1");$before=$dispatchCount();
 try{$dispatch->sendComposed(1,$w,1,$old,bin2hex(random_bytes(16)),$input);throw new RuntimeException('PDF-time drift accepted');}catch(PermissionConflict){}finally{$duringDispatchPdf=null;$pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$oldTitle]);}
 repairAssert($dispatchCount()===$before,'PDF drift reached transport');

 // Personal sender uses real tenant grants; only OAuth itself is replaced with a local deterministic token.
 if(!App\Core\DatabaseSchema::hasColumn($pdo,'users','reply_to_email'))$pdo->exec('ALTER TABLE users ADD reply_to_email VARCHAR(190) NULL');
 foreach(['162_m365_multi_accounts_mailboxes.sql','196_m365_mailbox_graph_id.sql']as$f)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$f))as$sql)if(preg_match('/(?:CREATE TABLE IF NOT EXISTS|ALTER TABLE|UPDATE) user_m365_/', $sql))$pdo->exec($sql);
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/383_tenant_m365_sender_grants.sql'))as$sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,granted_scopes,created_at,updated_at) VALUES(801,1,'synthetic-entra','synthetic-actor','personal@example.invalid','Personal','Mail.Send',NOW(),NOW())");
 $pdo->exec("INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,mailbox_type,can_send,created_at,updated_at) VALUES(801,801,'personal@example.invalid','Personal','personal',1,NOW(),NOW())");
 $s=$pdo->query('SELECT '.TenantM365SenderAccess::COLUMNS.' FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id JOIN users u ON u.id=c.user_id WHERE m.id=801');$senderRow=$s->fetch();
 $pdo->prepare('INSERT INTO tenant_m365_sender_grants(tenant_id,mailbox_id,identity_hash,is_allowed,revision,updated_by) VALUES(?,801,?,1,1,1)')->execute([$w,TenantM365SenderAccess::identity($senderRow)]);
 $personal=$input+['sender_mailbox_id'=>'801'];$resetDispatch();$key=bin2hex(random_bytes(16));$expected=$version();$count=$dispatchCount();
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$personal)==='sent','Personal composed delivery failed');repairAssert($dispatchTransport->messages[$count]->fromEmail==='personal@example.invalid','Personal sender changed');
 $calls=M365ConnectionTokenService::$calls;repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$personal)==='sent'&&M365ConnectionTokenService::$calls===$calls,'Replay refreshed OAuth');
 $dispatchFailure('personal grant',fn()=>$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=801'),fn()=>$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE mailbox_id=801'),$personal);
 $resetDispatch();M365ConnectionTokenService::$during=fn()=>$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=801');$before=$dispatchCount();
 try{$dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$personal);throw new RuntimeException('OAuth-time revocation accepted');}catch(DomainException){}finally{M365ConnectionTokenService::$during=null;$other->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE mailbox_id=801');}
 repairAssert($dispatchCount()===$before,'OAuth revocation reached transport');

 // Global Sysadmin needs neither membership nor an explicit own-mailbox grant; live revocation still applies.
 $pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(1,90)');
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=801');
 $deny('pdf.send');$deny('customer_link.open');
 try{
  $resetDispatch();$before=$dispatchCount();
  repairAssert($dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$personal)==='sent'&&$dispatchCount()===$before+1,'Sysadmin blocked by membership/action/own mailbox grant');
  $dispatchFailure('Sysadmin role revoked',fn()=>$other->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90'),fn()=>$other->exec('INSERT INTO user_roles(user_id,role_id) VALUES(1,90)'),$personal);
  $dispatchFailure('Sysadmin account locked',fn()=>$other->exec("UPDATE users SET status='locked' WHERE id=1"),fn()=>$other->exec("UPDATE users SET status='active' WHERE id=1"),$personal);
  $resetDispatch();$pdo->exec('UPDATE user_m365_connections SET user_id=2 WHERE id=801');$before=$dispatchCount();
  try{$dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$personal);throw new RuntimeException('Sysadmin used another personal connection');}catch(DomainException){}finally{$pdo->exec('UPDATE user_m365_connections SET user_id=1 WHERE id=801');}
  repairAssert($dispatchCount()===$before,'Foreign personal sender reached transport');
 }finally{
  $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');
  $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
  $pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE mailbox_id=801');$restore('pdf.send');$restore('customer_link.open');
 }

 if(defined('TENANT_OFFER_MAIL_FORM_TEST'))require __DIR__.'/tenant_offer_mail_form_cases.php';
 if(defined('TENANT_OFFER_SALES_DISPATCH_TEST'))require __DIR__.'/tenant_offer_sales_dispatch_cases.php';
 if(defined('TENANT_OFFER_MAIL_SUBMISSION_TEST'))require __DIR__.'/tenant_offer_mail_submission_cases.php';
 if(defined('TENANT_OFFER_DELIVERED_STATE_TEST'))require __DIR__.'/tenant_offer_delivered_state_cases.php';
 if(defined('TENANT_OFFER_COMPLETION_TEST'))require __DIR__.'/tenant_offer_completion_cases.php';
 if(defined('TENANT_OFFER_LEAD_EVENT_TEST'))require __DIR__.'/tenant_offer_lead_event_cases.php';
 if(defined('TENANT_OFFER_RECONCILIATION_RESULT_TEST'))require __DIR__.'/tenant_offer_reconciliation_result_cases.php';
 if(defined('TENANT_OFFER_LINK_MAIL_TEST'))require __DIR__.'/tenant_offer_link_mail_cases.php';
 $resetDispatch();$key=bin2hex(random_bytes(16));$expected=$version();$dispatchTransport->fail=true;$before=$dispatchCount();
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$input)==='uncertain','Started transport failure lost ambiguity');
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$input)==='uncertain'&&$dispatchCount()===$before+1,'Uncertain delivery retried');$dispatchTransport->fail=false;
 repairAssert(!$pdo->inTransaction(),'Dispatch leaked transaction');
 echo "Composed PDF dispatch: exact HTML/envelope/PDF/archive/message-proof binding, post-commit account/membership/action/link/release/approval/content/profile/proof/mailbox revocation, PDF/OAuth-time changes, personal sender, Sysadmin no-grant/membership/deny bypass with live account/role checks and foreign-connection denial, replay separation and uncertain-transport suppression passed.\n";
}finally{
 $pdo->afterCommit=null;
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dispatchRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as$file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($dispatchRoot);
}
