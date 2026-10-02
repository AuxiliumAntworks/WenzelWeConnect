<?php
// Included after delivery tests, inside their socket-only synthetic database and archive root.
$matrix=require __DIR__.'/tenant_offer_approval_status_matrix.php';
$historicalDocuments=$pdo->query('SELECT * FROM offer_documents ORDER BY id')->fetchAll();
$historicalFiles=[];
foreach($historicalDocuments as $doc){$path=$root.'/'.$doc['file_path'];if(is_file($path))$historicalFiles[$path]=hash_file('sha256',$path);}
$historicalDeliveries=$pdo->query('SELECT * FROM tenant_offer_deliveries ORDER BY id')->fetchAll();
$historicalLinks=$pdo->query('SELECT * FROM tenant_offer_customer_links ORDER BY id')->fetchAll();
$stamp='2026-01-02 12:00:00';$stateRequests=0;$stateDecisions=0;
foreach($matrix as $status=>[$requestedStatus,$rejectedStatus]){
 foreach(['not_requested','requested','approved','rejected'] as $prior){
  $pdo->prepare('UPDATE offers SET status=?,approval_status=?,sent_at=? WHERE id=1')->execute([$status,$prior,$stamp]);
  $beforeRows=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll();
  repairAssert($call(1,'request',['approver_contact_ids'=>[12]])==='requested','Existing request state blocked: '.$status.'/'.$prior);
  $saved=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
  repairAssert($saved['status']===$requestedStatus&&$saved['approval_status']==='requested'&&$saved['sent_at']===$stamp,'Wrong request transition: '.$status.'/'.$prior);
  $audit=json_decode($pdo->query('SELECT before_values FROM tenant_offer_workflow_audit ORDER BY id DESC LIMIT 1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
  repairAssert($audit['approvals']===$beforeRows,'Previous round lost from audit');$stateRequests++;
 }
 foreach(['approve','reject'] as $action){
  $call(1,'request',['approver_contact_ids'=>[12]]);
  $pdo->prepare('UPDATE offers SET status=? WHERE id=1')->execute([$status]);
  repairAssert($call(2,$action)===($action==='approve'?'approved':'rejected'),'Open approval blocked by status/delivery: '.$status.'/'.$action);
  $saved=$pdo->query('SELECT status,sent_at FROM offers WHERE id=1')->fetch();
  $expected=$action==='approve'?'approved':($status==='approval_pending'?'review':$status);
  repairAssert($saved['status']===$expected&&$saved['sent_at']===$stamp,'Wrong decision transition: '.$status.'/'.$action);$stateDecisions++;
 }
}
// Real workflow, distinct PDF bytes for consecutive rounds, old signed forms and deferred notices.
$stateTransport=new class implements App\Services\MailTransport {public array $messages=[];public function send(App\Services\MailMessage $mail):bool{$this->messages[]=$mail;return true;}};
$stateNotifier=new App\Tenancy\TenantOfferApprovalNotification($pdo,$stateTransport);
$statePdf=static function()use($pdo,$w):array{return ['binary'=>"%PDF-1.7\n".$pdo->query('SELECT title FROM offers WHERE id=1')->fetchColumn()."\n%%EOF\n",'content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1)];};
$stateFlow=new App\Tenancy\TenantOfferApprovalWorkflow($pdo,$root,$statePdf,$stateNotifier);
$stateRun=static function(int $actor,string $action,array $input=[])use($stateFlow,$approval,$w):string{return $stateFlow->execute($actor,$w,1,$action,$approval->version($actor,$w,1,$action),bin2hex(random_bytes(16)),$input);};
foreach(['approved','sent','accepted','archived','custom_stage'] as $status){
 $pdo->prepare("UPDATE offers SET title=?,status=?,approval_status='approved',sent_at=? WHERE id=1")->execute(['Round A '.$status,$status,$stamp]);
 $stateRun(1,'request',['approver_contact_ids'=>[12]]);
 $oldBinding=$pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE offer_id=1')->fetch();
 $oldDecision=$approval->version(2,$w,1,'approve');
 $oldNotice=$pdo->query("SELECT id FROM tenant_offer_approval_notifications WHERE recipient_contact_id=12 ORDER BY id DESC LIMIT 1")->fetchColumn();
 $pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='pending' WHERE id=?")->execute([$oldNotice]);
 $pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute(['Round B '.$status]);
 $beforeMail=count($stateTransport->messages);$beforeRows=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll();
 $stateRun(1,'request',['approver_contact_ids'=>[12],'approval_mode'=>'any']);
 $newBinding=$pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE offer_id=1')->fetch();
 repairAssert($oldBinding['document_id']!==$newBinding['document_id']&&$oldBinding['business_hash']!==$newBinding['business_hash'],'Re-request failed to append a distinct current PDF');
 repairAssert(count($stateTransport->messages)===$beforeMail+1,'New round notification missing');
 $conflict(fn()=>$stateFlow->execute(2,$w,1,'approve',$oldDecision,bin2hex(random_bytes(16)),[]));
 repairAssert($stateNotifier->dispatchPending()['skipped']===1,'Old round pending mail revived');
 repairAssert($stateRun(2,'approve')==='approved','Re-request could not be approved');
 $approvedBinding=$pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE offer_id=1')->fetch();
 $pdo->beginTransaction();
 $approvedBytes=(new App\Tenancy\TenantOfferArchive($pdo,$root))->forWorkflow(2,$w,1,(int)$approvedBinding['document_id'],'approval.approve');
 $pdo->commit();
 repairAssert($approvedBytes==="%PDF-1.7\nRound B $status\n%%EOF\n",'Approval used old PDF bytes');
 repairAssert($pdo->query('SELECT sent_at FROM offers WHERE id=1')->fetchColumn()===$stamp,'Re-request cleared delivery evidence');
 $fails(fn()=>(new App\Tenancy\TenantOfferAccess($pdo))->editable(1,$w,1));
}
// Re-request failure preserves the previous round, binding, files and outbox atomically.
$pdo->exec("CREATE TRIGGER fail_re_request BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic re-request rollback'");
$roundState=static function()use($pdo,$fileCount,$stateTransport):array{return [$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE offer_id=1')->fetch(),$pdo->query('SELECT * FROM tenant_offer_approval_notifications ORDER BY id')->fetchAll(),$fileCount(),count($stateTransport->messages)];};
$beforeFailure=$roundState();try{$stateRun(1,'request',['approver_contact_ids'=>[12]]);throw new RuntimeException('Re-request audit failure ignored');}catch(PDOException){}
repairAssert($roundState()===$beforeFailure,'Failed re-request destroyed previous round or PDF binding');$pdo->exec('DROP TRIGGER fail_re_request');
// Business hash, foreign tenant, hidden offers, live rights and replay still apply.
$stateRun(1,'request',['approver_contact_ids'=>[12]]);$pdo->exec("UPDATE offers SET title='Changed after repeated request' WHERE id=1");
$conflict(fn()=>$stateRun(2,'approve'));
$fails(fn()=>$approval->version(1,$g,1,'request'));
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.request',0)");$fails(fn()=>$stateRun(1,'request',['approver_contact_ids'=>[12]]));$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND action_code='action.offers.approval.request'");
$pdo->exec('UPDATE offers SET hidden_at=NOW() WHERE id=1');$fails(fn()=>$stateRun(1,'request',['approver_contact_ids'=>[12]]));$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
$repeatKey=bin2hex(random_bytes(16));$approval->execute(1,$w,1,'request',$approval->version(1,$w,1,'request'),$repeatKey,['approver_contact_ids'=>[12]]);
$conflict(fn()=>$approval->execute(1,$w,1,'request',$approval->version(1,$w,1,'request'),$repeatKey,['approver_contact_ids'=>[12]]));
foreach($historicalDocuments as $oldDoc){$q=$pdo->prepare('SELECT * FROM offer_documents WHERE id=?');$q->execute([$oldDoc['id']]);repairAssert($q->fetch()===$oldDoc,'Historical archive metadata changed');}
foreach($historicalFiles as $path=>$sha)repairAssert(is_file($path)&&hash_file('sha256',$path)===$sha,'Historical PDF changed');
repairAssert($pdo->query('SELECT * FROM tenant_offer_deliveries ORDER BY id')->fetchAll()===$historicalDeliveries,'Historical deliveries changed');
repairAssert($pdo->query('SELECT * FROM tenant_offer_customer_links ORDER BY id')->fetchAll()===$historicalLinks,'Existing customer links changed');
echo "Approval state parity: $stateRequests requests/$stateDecisions decisions, repeated round/PDF/mail, stale forms, business drift, immutable history, edit locks and atomic rollback passed.\n";
