<?php
$resultService=new App\Tenancy\TenantTenderResult($pdo,$root);
repairAssert(!$resultService->allowed(1,$w,$at),'Result permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.result',3)");
repairAssert($resultService->allowed(1,$w,$at),'Explicit result permission ineffective');
$resultExpected=$approval->version(1,$w,$at);$resultKey=bin2hex(random_bytes(16));$decidedAt=(new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna')))->format('Y-m-d\TH:i');
$blocked(fn()=>$resultService->record(1,$g,$at,$submissionId,$resultExpected,$resultKey,'won','Award 1','','',$decidedAt),'Result crossed tenant');
foreach([['open','Award 1','','',$decidedAt],['won',str_repeat('x',501),'','',$decidedAt],['lost','Award 1','','',$decidedAt],['won','Award 1','','',(new DateTimeImmutable('+1 hour',new DateTimeZone('Europe/Vienna')))->format('Y-m-d\TH:i')]] as [$outcome,$reference,$reason,$note,$when]){
 try{$resultService->record(1,$w,$at,$submissionId,$resultExpected,bin2hex(random_bytes(16)),$outcome,$reference,$reason,$note,$when);throw new RuntimeException('Invalid tender result accepted');}catch(InvalidArgumentException){}
}
$pdo->exec("CREATE TRIGGER reject_tender_result BEFORE INSERT ON tenant_tender_results FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result failure'");
try{$resultService->record(1,$w,$at,$submissionId,$resultExpected,$resultKey,'won','Award 1','','Result note',$decidedAt);throw new RuntimeException('Result write failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_result');repairAssert($service->find(1,$w,$at)['status_code']==='submitted'&&$resultService->current(1,$w,$at)===null,'Failed result changed state');
$resultId=$resultService->record(1,$w,$at,$submissionId,$resultExpected,$resultKey,'won','Award 1','','Result note',$decidedAt);
repairAssert($resultService->record(1,$w,$at,$submissionId,$resultExpected,$resultKey,'won','Award 1','','Result note',$decidedAt)===$resultId,'Result replay duplicated');
$blocked(fn()=>$resultService->record(1,$w,$at,$submissionId,$resultExpected,$resultKey,'lost','Award 1','Changed','Result note',$decidedAt),'Changed result replay accepted');
$resultRecord=$resultService->current(1,$w,$at);repairAssert($resultRecord['outcome']==='won'&&$resultRecord['external_reference']==='Award 1'&&$resultRecord['note']==='Result note','Result proof incomplete');
repairAssert($service->find(1,$w,$at)['status_code']==='won','Tender result status not protected');
repairAssert(str_starts_with($approval->approvedDownload(1,$w,$at,$next)['bytes'],'PK'),'Approved package unavailable after result');
$blocked(fn()=>$service->save(1,$w,$at,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at)),bin2hex(random_bytes(16)),$data),'Finished tender editable');
$blocked(fn()=>$resultService->current(1,$g,$at),'Result proof crossed tenant');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.result',0)");repairAssert($resultService->current(1,$w,$at)!==null,'Reading result required result write right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.result'");
repairAssert(!isset($service->statuses()['won'],$service->statuses()['lost'])&&isset($service->statuses(false)['won'],$service->statuses(false)['lost']),'Result statuses exposed for manual editing or hidden from display');
foreach(['lost','won'] as $optionalOutcome){
$optionalReason=$optionalOutcome==='lost'?'Price':'';
$lostTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$lostVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$lostTender));
$docs->store(1,$w,$lostTender,$lostVersion,bin2hex(random_bytes(16)),'lost-final.txt','final','Lost final content');
$lostRound=$approval->request(1,$w,$lostTender,$approval->version(1,$w,$lostTender),bin2hex(random_bytes(16)),'any',[1]);
repairAssert($approval->decide(1,$w,$lostTender,$lostRound,$approval->version(1,$w,$lostTender),bin2hex(random_bytes(16)),'approved','')==='approved','Lost-case approval failed');
$lostSubmission=$submission->record(1,$w,$lostTender,$lostRound,$approval->version(1,$w,$lostTender),bin2hex(random_bytes(16)),'email','','','',$submittedAt);
repairAssert($submission->current(1,$w,$lostTender)['destination']===''&&$submission->current(1,$w,$lostTender)['external_reference']==='','Empty submission metadata did not persist');
$resultService->record(1,$w,$lostTender,$lostSubmission,$approval->version(1,$w,$lostTender),bin2hex(random_bytes(16)),$optionalOutcome,'',$optionalReason,'',$decidedAt);
repairAssert($service->find(1,$w,$lostTender)['status_code']===$optionalOutcome&&(string)$resultService->current(1,$w,$lostTender)['reason']===$optionalReason,'Lost result not persisted with required reason');
repairAssert($resultService->current(1,$w,$lostTender)['external_reference']==='','Empty result reference did not persist');
}
$blocked(fn()=>$docs->store(1,$w,$at,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at)),bin2hex(random_bytes(16)),'after-result.txt','final','Changed'),'Result did not lock documents');
echo "Tender result: explicit rights, submission/package binding, validation, rollback, replay, protected outcome and read boundaries passed.\n";
