<?php
use App\Tenancy\{TenantOfferDeliveryCompletion,TenantOfferSentLead,TenantOfferMailResult,TenantOfferMailSubmission,TenantOfferMailPageData,PermissionFormContext};
$completion=new TenantOfferDeliveryCompletion($pdo,$dispatchRoot,new TenantOfferSentLead($pdo));
$mail=['to'=>'completion@example.invalid','subject'=>'Confirmed customer transport','body'=>'<p>Preserved content</p>'];
$readAttempt=static function(string $key)use($pdo,$w):array{$s=$pdo->prepare('SELECT * FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=?');$s->execute([$w,$key]);return $s->fetch(PDO::FETCH_ASSOC);};
$readQuery=static function(string $key)use($pdo,$w):array{$url=(new TenantOfferMailResult($pdo))->redirect(1,$w,1,$key);parse_str(parse_url($url,PHP_URL_QUERY),$q);return $q;};
$triggers=[
 'status'=>"CREATE TRIGGER completion_fault BEFORE UPDATE ON offers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC status failure'",
 'lead'=>"CREATE TRIGGER completion_fault BEFORE INSERT ON leads FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC lead failure'",
 'archive'=>"CREATE TRIGGER completion_fault BEFORE INSERT ON offer_documents FOR EACH ROW BEGIN IF NEW.archive_event='sent' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC archive failure'; END IF; END",
 'audit'=>"CREATE TRIGGER completion_fault BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code='pdf.send' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC audit failure'; END IF; END",
 'step_log'=>"CREATE TRIGGER completion_fault BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code LIKE 'pdf.send.completion.%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC step log failure'; END IF; END",
];
foreach($triggers as$failed=>$sql){
 $resetDispatch();$key=bin2hex(random_bytes(16));$expected=$version();
 $dispatchTransport->during=static function()use($pdo,$sql,&$dispatchTransport):void{$dispatchTransport->during=null;$pdo->exec($sql);};
 try{repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='sent','Follow-up failure changed transport: '.$failed);}
 finally{$dispatchTransport->during=null;$pdo->exec('DROP TRIGGER IF EXISTS completion_fault');}
 $attempt=$readAttempt($key);$id=(int)$attempt['id'];$steps=TenantOfferDeliveryCompletion::results($pdo,$w,1,$id);
 repairAssert($attempt['status']==='sent'&&$attempt['completed_at']!==null,'Confirmation not durable: '.$failed);
 foreach(['status','lead','archive','audit']as$step)repairAssert($steps[$step]===($failed==='step_log'?'missing':($failed===$step?'failed':'done')),'Independent result lost: '.$failed.'/'.$step);
 $query=$readQuery($key);repairAssert(isset($query['mail_sent'],$query['mail_followup_error'])&&!isset($query['mail_error']),'Wrong failure flags: '.$failed);
 repairAssert(isset($query[($failed==='archive'||$failed==='step_log')?'pdf_archive_error':'pdf_archived']),'Archive success invented/lost: '.$failed);
 $before=$databaseState();$count=$dispatchCount();repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='sent'&&$count===$dispatchCount()&&$before===$databaseState(),'Failure replay resent/repeated effects');
 // Explicit duplicate completion is a no-op when outcomes have been recorded, including failed steps.
 if($failed!=='step_log'){$completion->complete(1,$w,1,$id,$dispatchPdf);repairAssert($before===$databaseState(),'Completion duplicated a completed or failed effect');}
 $before=$databaseState();$completion->complete(1,$g,1,$id,$dispatchPdf);$completion->complete(1,$w,4,$id,$dispatchPdf);$completion->complete(1,$w,1,$id,"%PDF-false");repairAssert($before===$databaseState(),'Foreign context/PDF wrote completion results');
}
// The HTTP response preserves known transport success even if durable confirmation itself cannot be stored.
$resetDispatch();$secret=str_repeat('c',64);$workspace='completion-http';$page=(new TenantOfferMailPageData($pdo))->data(1,$w,1,$workspace,$secret);
$posted=$page['mailForm']+['offer_id'=>'1','to_email'=>'storage@example.invalid','subject'=>'Confirmation storage outage','body'=>'<p>Prepared PDF</p>'];
$ctx=PermissionFormContext::verify($posted['context'],$posted['signature'],$secret,1);
$dispatchTransport->during=static function()use($pdo,&$dispatchTransport):void{$dispatchTransport->during=null;$pdo->exec("CREATE TRIGGER completion_fault BEFORE UPDATE ON tenant_offer_deliveries FOR EACH ROW BEGIN IF NEW.status='sent' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC confirmation outage'; END IF; END");};
try{$url=(new TenantOfferMailSubmission($pdo,$dispatchRoot,$dispatch))->submit(1,$w,1,$workspace,$secret,$posted);}
finally{$dispatchTransport->during=null;$pdo->exec('DROP TRIGGER IF EXISTS completion_fault');}
parse_str(parse_url($url,PHP_URL_QUERY),$query);repairAssert(isset($query['mail_sent'],$query['mail_log_error'],$query['mail_followup_error'])&&!isset($query['pdf_archived'],$query['mail_error']),'Known transport success misreported after storage outage');
repairAssert($readAttempt($ctx['request'])['status']==='sending','Storage outage invented durable confirmation or transport failure');
$count=$dispatchCount();(new TenantOfferMailSubmission($pdo,$dispatchRoot,$dispatch))->submit(1,$w,1,$workspace,$secret,$posted);repairAssert($dispatchCount()===$count,'Confirmation storage outage retried customer transport');
// Manual confirmation survives an independently failing archive and does not repeat on replay.
$resetDispatch();$dispatchTransport->fail=true;$key=bin2hex(random_bytes(16));
try{repairAssert($dispatch->sendComposed(1,$w,1,$version(),$key,$mail)==='uncertain','Synthetic ambiguous transport missing');}finally{$dispatchTransport->fail=false;}
$id=(int)$readAttempt($key)['id'];$request=bin2hex(random_bytes(16));$pdo->exec($triggers['archive']);
try{repairAssert($dispatch->reconcile(1,$w,1,$id,'confirmed_sent','SYNTHETIC transport evidence',$request)==='sent','Archive failure undid manual confirmation');}finally{$pdo->exec('DROP TRIGGER IF EXISTS completion_fault');}
$steps=TenantOfferDeliveryCompletion::results($pdo,$w,1,$id);repairAssert($steps['archive']==='failed'&&$steps['lead']==='done'&&$readAttempt($key)['status']==='sent','Reconciliation lost independent effects');
$before=$databaseState();$count=$dispatchCount();$dispatch->reconcile(1,$w,1,$id,'confirmed_sent','SYNTHETIC transport evidence',$request);repairAssert($before===$databaseState()&&$count===$dispatchCount(),'Reconciliation replay repeated effects');
$resetDispatch();
echo "Completion: confirmed transport survives status/lead/archive/audit/result-write failures; accurate persisted HTTP flags; replay, independent/idempotent effects, tenant/offer/PDF isolation, storage outage without resend, and manual confirmation with failed archive passed.\n";
