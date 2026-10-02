<?php
$submission=new App\Tenancy\TenantTenderSubmission($pdo,$root);
repairAssert(!$submission->allowed(1,$w,$at),'Submission permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.submission',3)");
repairAssert($submission->allowed(1,$w,$at),'Explicit submission permission ineffective');
$submissionExpected=$approval->version(1,$w,$at);$submissionKey=bin2hex(random_bytes(16));$submittedAt=(new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna')))->format('Y-m-d\TH:i');
$blocked(fn()=>$submission->record(1,$g,$at,$next,$submissionExpected,$submissionKey,'portal','Portal A','Receipt 1','',$submittedAt),'Submission crossed tenant');
$blocked(fn()=>$submission->record(1,$w,$at,$roundId,$submissionExpected,$submissionKey,'portal','Portal A','Receipt 1','',$submittedAt),'Rejected round submitted');
foreach([['ftp','Portal A','Receipt 1','',$submittedAt],['portal',str_repeat('x',501),'Receipt 1','',$submittedAt],['portal','Portal A',"bad\x00reference",'',$submittedAt],['portal','Portal A','Receipt 1','',(new DateTimeImmutable('+1 hour',new DateTimeZone('Europe/Vienna')))->format('Y-m-d\TH:i')]] as [$channel,$destination,$reference,$note,$when]){
 try{$submission->record(1,$w,$at,$next,$submissionExpected,bin2hex(random_bytes(16)),$channel,$destination,$reference,$note,$when);throw new RuntimeException('Invalid submission accepted');}catch(InvalidArgumentException){}
}
$pdo->exec("CREATE TRIGGER reject_tender_submission BEFORE INSERT ON tenant_tender_submissions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic submission failure'");
try{$submission->record(1,$w,$at,$next,$submissionExpected,$submissionKey,'portal','Portal A','Receipt 1','Proof note',$submittedAt);throw new RuntimeException('Submission audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_submission');repairAssert($service->find(1,$w,$at)['status_code']==='approval'&&$submission->current(1,$w,$at)===null,'Failed submission changed state');
$workflowSummary=new App\Tenancy\TenantTenderWorkflow($pdo,$root);
repairAssert($workflowSummary->summary(1,$w,$at)['submitted_at']===null,'Missing submission fabricated a timeline date');
$submissionId=$submission->record(1,$w,$at,$next,$submissionExpected,$submissionKey,'portal','Portal A','Receipt 1','Proof note',$submittedAt);
repairAssert($submission->record(1,$w,$at,$next,$submissionExpected,$submissionKey,'portal','Portal A','Receipt 1','Proof note',$submittedAt)===$submissionId,'Submission replay duplicated');
$blocked(fn()=>$submission->record(1,$w,$at,$next,$submissionExpected,$submissionKey,'email','Portal A','Receipt 1','Proof note',$submittedAt),'Changed submission replay accepted');
$record=$submission->current(1,$w,$at);repairAssert($record['channel']==='portal'&&$record['destination']==='Portal A'&&$record['external_reference']==='Receipt 1'&&$record['note']==='Proof note','Submission proof incomplete');
repairAssert($workflowSummary->summary(1,$w,$at)['submitted_at']===$record['submitted_at'],'Timeline must use actual submission time');
repairAssert($service->find(1,$w,$at)['status_code']==='submitted','Submission status not protected');
repairAssert(str_starts_with($approval->approvedDownload(1,$w,$at,$next)['bytes'],'PK'),'Approved package unavailable after submission');
$blocked(fn()=>$service->save(1,$w,$at,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at)),bin2hex(random_bytes(16)),$data),'Submitted tender editable');
$blocked(fn()=>$submission->current(1,$g,$at),'Submission proof crossed tenant');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");$blocked(fn()=>$submission->current(1,$w,$at),'Submission proof ignored document rights');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.documents'");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.submission',0)");repairAssert($submission->current(1,$w,$at)!==null,'Reading proof required submission write right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.submission'");
echo "Tender submission proof: explicit rights, approved-round binding, validation, atomic rollback, replay, protected status, retained package and tenant/document read boundaries passed.\n";
