<?php
$correction=new App\Tenancy\TenantTenderCorrection($pdo,$root);
repairAssert(!$correction->allowed(1,$w,$at,'result')&&!$correction->allowed(1,$w,$at,'submission'),'Correction permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.result.correction',3),($w,1,'tenders.submission.correction',3)");
repairAssert($correction->allowed(1,$w,$at,'result')&&$correction->allowed(1,$w,$at,'submission'),'Explicit correction rights ineffective');
$withdrawExpected=$approval->version(1,$w,$at);$withdrawKey=bin2hex(random_bytes(16));
try{$correction->withdrawResult(1,$w,$at,$resultId,$withdrawExpected,bin2hex(random_bytes(16)),'');throw new RuntimeException('Empty correction reason accepted');}catch(InvalidArgumentException){}
$blocked(fn()=>$correction->withdrawResult(1,$g,$at,$resultId,$withdrawExpected,$withdrawKey,'Wrong award'),'Result correction crossed tenant');
$pdo->exec("CREATE TRIGGER reject_tender_result_withdrawal BEFORE INSERT ON tenant_tender_result_withdrawals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result correction failure'");
try{$correction->withdrawResult(1,$w,$at,$resultId,$withdrawExpected,$withdrawKey,'Wrong award');throw new RuntimeException('Result correction failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_result_withdrawal');repairAssert($service->find(1,$w,$at)['status_code']==='won'&&$resultService->current(1,$w,$at)!==null,'Failed result correction changed state');
$resultWithdrawal=$correction->withdrawResult(1,$w,$at,$resultId,$withdrawExpected,$withdrawKey,'Wrong award');
repairAssert($correction->withdrawResult(1,$w,$at,$resultId,$withdrawExpected,$withdrawKey,'Wrong award')===$resultWithdrawal,'Result correction replay duplicated');
$blocked(fn()=>$correction->withdrawResult(1,$w,$at,$resultId,$withdrawExpected,$withdrawKey,'Different reason'),'Changed result correction replay accepted');
repairAssert($service->find(1,$w,$at)['status_code']==='submitted'&&$resultService->current(1,$w,$at)===null,'Result correction did not restore submitted state');
$history=$correction->history(1,$w,$at);repairAssert($history['results'][0]['withdrawal_reason']==='Wrong award','Result correction history incomplete');
$correctedResult=$resultService->record(1,$w,$at,$submissionId,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'lost','Corrected decision','Commercial reason','Corrected result',$decidedAt);
$blocked(fn()=>$correction->withdrawSubmission(1,$w,$at,$submissionId,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'Wrong submission'),'Active result did not protect submission');
$secondWithdrawal=$correction->withdrawResult(1,$w,$at,$correctedResult,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'Result belongs to another notice');
repairAssert($secondWithdrawal!==$resultWithdrawal&&$service->find(1,$w,$at)['status_code']==='submitted','Second result correction failed');
$submissionExpected=$approval->version(1,$w,$at);$submissionWithdrawKey=bin2hex(random_bytes(16));
try{$correction->withdrawSubmission(1,$w,$at,$submissionId,$submissionExpected,bin2hex(random_bytes(16)),'');throw new RuntimeException('Empty submission correction reason accepted');}catch(InvalidArgumentException){}
$pdo->exec("CREATE TRIGGER reject_tender_submission_withdrawal BEFORE INSERT ON tenant_tender_submission_withdrawals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic submission correction failure'");
try{$correction->withdrawSubmission(1,$w,$at,$submissionId,$submissionExpected,$submissionWithdrawKey,'Wrong submission');throw new RuntimeException('Submission correction failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_submission_withdrawal');repairAssert($service->find(1,$w,$at)['status_code']==='submitted'&&$submission->current(1,$w,$at)!==null,'Failed submission correction changed state');
$submissionWithdrawal=$correction->withdrawSubmission(1,$w,$at,$submissionId,$submissionExpected,$submissionWithdrawKey,'Wrong submission');
repairAssert($correction->withdrawSubmission(1,$w,$at,$submissionId,$submissionExpected,$submissionWithdrawKey,'Wrong submission')===$submissionWithdrawal,'Submission correction replay duplicated');
$blocked(fn()=>$correction->withdrawSubmission(1,$w,$at,$submissionId,$submissionExpected,$submissionWithdrawKey,'Different reason'),'Changed submission correction replay accepted');
repairAssert($service->find(1,$w,$at)['status_code']==='approval'&&$submission->current(1,$w,$at)===null,'Submission correction did not restore approval state');
repairAssert((new App\Tenancy\TenantTenderWorkflow($pdo,$root))->summary(1,$w,$at)['submitted_at']===null,'Withdrawn submission remains in timeline');
$newSubmission=$submission->record(1,$w,$at,$next,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'email','Correct portal','Receipt corrected','Corrected submission',$submittedAt);
repairAssert($newSubmission!==$submissionId&&$submission->current(1,$w,$at)['id']===$newSubmission,'Corrected submission did not create a new record');
$finalResult=$resultService->record(1,$w,$at,$newSubmission,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'won','Final award','','Final result',$decidedAt);
repairAssert($finalResult!==$resultId&&$service->find(1,$w,$at)['status_code']==='won','Corrected result did not create a new final record');
$history=$correction->history(1,$w,$at);repairAssert(count(array_filter($history['results'],fn($entry)=>!empty($entry['withdrawn_at'])))===2&&count(array_filter($history['submissions'],fn($entry)=>!empty($entry['withdrawn_at'])))===1,'Correction history lost superseded records');
repairAssert(str_starts_with($approval->approvedDownload(1,$w,$at,$next)['bytes'],'PK'),'Package unavailable after correction cycle');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.result.correction',0),(1,$w,'tenders.submission.correction',0)");repairAssert($correction->history(1,$w,$at)['results']!==[],'Reading correction history required correction right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code IN ('tenders.result.correction','tenders.submission.correction')");
echo "Tender corrections: append-only result/submission withdrawal, mandatory reason, rollback, replay, protected order, re-entry, final status and read history passed.\n";
