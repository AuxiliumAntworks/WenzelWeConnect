<?php
declare(strict_types=1);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.approval.approve',1),($w,1,'offers','action.offers.documents.approval.reject',1)");
$review=static function(string $mode='all',string $own='pending',string $other='pending',int $actor=1,int $doc=21)use($pdo):void{
    $pdo->prepare('UPDATE customer_documents SET status="internal_review",public_enabled=0,approval_mode=?,updated_at="2026-10-16 08:00:00" WHERE id=?')->execute([$mode,$doc]);
    $pdo->exec('DELETE FROM customer_document_approvals WHERE document_id='.$doc);
    $insert=$pdo->prepare('INSERT INTO customer_document_approvals(document_id,approver_user_id,status,comment,created_at,updated_at) VALUES(?,?,?,"Historical comment",NOW(),NOW())');
    if($own!=='none')$insert->execute([$doc,$actor,$own]);
    if($other!=='none')$insert->execute([$doc,2,$other]);
};
$approvals=static function(int $doc=21)use($pdo):array{
    $a=$pdo->query('SELECT approver_user_id,status,comment FROM customer_document_approvals WHERE document_id='.$doc.' ORDER BY approver_user_id')->fetchAll(PDO::FETCH_ASSOC);
    return $a;
};
$decision=static function(string $action,string $expected,string $request,string $comment=' Prüfnachweis ',int $actor=1,int $doc=21)use($service,$w):array{
    return $service->apply($actor,$w,1,$doc,$action,$expected,$request,comment:$comment);
};
foreach([21,22] as $doc)foreach(['any','all'] as $mode)foreach(['approve','reject'] as $action)foreach(['pending','approved','rejected','none'] as $other){
    $review($mode,other:$other,doc:$doc);
    $pdo->beginTransaction();customerDocumentDecisionReference($pdo,$doc,1,$action,['comment'=>' Prüfnachweis ']);$expectedRow=$row($doc);$expectedApprovals=$approvals($doc);
    $expectedMetadata=json_decode($pdo->query('SELECT metadata_json FROM customer_document_events WHERE document_id='.$doc.' ORDER BY id DESC LIMIT 1')->fetchColumn(),true);$pdo->rollBack();
    $v=$version($action,doc:$doc);$decision($action,$v,bin2hex(random_bytes(16)),doc:$doc);$actualRow=$row($doc);
    unset($expectedRow['updated_at'],$actualRow['updated_at']);
    $metadata=json_decode($pdo->query('SELECT metadata_json FROM customer_document_events WHERE document_id='.$doc.' ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
    $check($expectedRow===$actualRow&&$expectedApprovals===$approvals($doc)&&array_intersect_key($metadata,$expectedMetadata)===$expectedMetadata,"deployed decision parity $doc/$mode/$action/$other");
}
foreach(['none','approved','rejected','not_required'] as $own){
 $review(own:$own);$v=$version('approve');$deny('normal actor without pending review '.$own,fn()=>$decision('approve',$v,bin2hex(random_bytes(16))));
}
foreach(['draft','approved','released','rejected','revoked'] as $status){
 $review();$pdo->prepare('UPDATE customer_documents SET status=? WHERE id=21')->execute([$status]);$v=$version('approve');
 $deny('closed review '.$status,fn()=>$decision('approve',$v,bin2hex(random_bytes(16))));
}
foreach(['approve','reject'] as $action){
 $review();$v=$version($action);$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.approval.$action',0)");
 $deny('dedicated decision right '.$action,fn()=>$decision($action,$v,bin2hex(random_bytes(16))));$pdo->exec('DELETE FROM tenant_user_action_overrides');
}
$review();$v=$version('approve');$request=bin2hex(random_bytes(16));$decision('approve',$v,$request);$before=$state();
$result=$decision('approve',$v,$request);$check($result['already_applied']&&$before===$state(),'partial decision replay does not duplicate own vote');
$deny('changed comment on replay',fn()=>$decision('approve',$v,$request,'Different comment'),App\Tenancy\PermissionConflict::class);
$pdo->prepare('UPDATE customer_documents SET public_enabled=0,status="revoked" WHERE id=21')->execute();$before=$state();$decision('approve',$v,$request);
$check($state()===$before&&$row()['status']==='revoked','old approval retry does not change later state');
$review();$v=$version('approve');$pdo->exec("UPDATE customer_document_approvals SET status='approved' WHERE document_id=21 AND approver_user_id=2");
$deny('concurrent other reviewer',fn()=>$decision('approve',$v,bin2hex(random_bytes(16))),App\Tenancy\PermissionConflict::class);
// Confirmed global override: finish immediately, without inventing somebody else's vote.
foreach(['any','all'] as $mode)foreach(['approve','reject'] as $action)foreach(['none','pending','approved','rejected'] as $own){
 $review($mode,$own,actor:3);$beforeRows=$approvals();$v=$version($action,actor:3);$request=bin2hex(random_bytes(16));$decision($action,$v,$request,actor:3);
 $afterRows=$approvals();$expectedStatus=$action==='approve'?'approved':'rejected';
 $other=array_values(array_filter($afterRows,static fn($a)=>(int)$a['approver_user_id']===2))[0];
 $actualOwn=array_values(array_filter($afterRows,static fn($a)=>(int)$a['approver_user_id']===3));
 $check($row()['status']===$expectedStatus&&(int)$row()['updated_by']===3&&count($beforeRows)===count($afterRows)&&$other['status']==='not_required',"Sysadmin immediate decision without fabricated votes $mode/$action/$own");
 $check($own==='none'?count($actualOwn)===0:($actualOwn[0]['status']===($own==='pending'?$expectedStatus:$own)),"Sysadmin preserves prior own decision $mode/$action/$own");
 $event=$pdo->query('SELECT user_id,comment,metadata_json FROM customer_document_events WHERE document_id=21 ORDER BY id DESC LIMIT 1')->fetch();
 $metadata=json_decode($event['metadata_json'],true);$audit=json_decode($pdo->query('SELECT new_data FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
 $check((int)$event['user_id']===3&&$event['comment']==='Prüfnachweis'&&$metadata['decision_authority']==='global_sysadmin'&&$audit['decision_authority']==='global_sysadmin',"actual Sysadmin recorded in event and audit $mode/$action/$own");
}
$review(actor:3,own:'none');$v=$version('approve',actor:3);$pdo->exec('DELETE FROM user_roles WHERE user_id=3');
$deny('Sysadmin decision authority revoked',fn()=>$decision('approve',$v,bin2hex(random_bytes(16)),actor:3));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
$review(actor:3,own:'none');$pdo->exec("UPDATE customer_documents SET status='draft' WHERE id=21");$v=$version('approve',actor:3);
$deny('Sysadmin cannot skip review state',fn()=>$decision('approve',$v,bin2hex(random_bytes(16)),actor:3));
foreach(['customer_document_events','audit_logs'] as $table){
 $review('any');$v=$version('approve');$request=bin2hex(random_bytes(16));
 $pdo->exec("CREATE TRIGGER reject_decision BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 $deny('decision rollback '.$table,fn()=>$decision('approve',$v,$request),PDOException::class);$pdo->exec('DROP TRIGGER reject_decision');
 $check($row()['status']==='internal_review'&&array_column($approvals(),'status')===['pending','pending'],'decision rollback retains every pending vote '.$table);
 $decision('approve',$v,$request);$check($row()['status']==='approved','decision retry after audit repair '.$table);
}
$review(actor:3,own:'none');$v=$version('approve',actor:3);$blocked=false;
$pdo->beforePrepare=static function(string $sql)use($pdo,$writer,&$blocked):void{
 if(!str_starts_with($sql,'UPDATE customer_documents SET status=?'))return;$pdo->beforePrepare=null;
 try{$writer->exec('DELETE FROM user_roles WHERE user_id=3');}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
};
$decision('approve',$v,bin2hex(random_bytes(16)),actor:3);$check($blocked,'live Sysadmin authority locked through decision commit');
