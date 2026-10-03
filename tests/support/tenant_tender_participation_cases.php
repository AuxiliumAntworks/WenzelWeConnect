<?php
$participation=new App\Tenancy\TenantTenderParticipation($pdo);
$stop=static fn(int $id,string $reason='Synthetic participation end')=>$participation->change(1,$w,$id,'not_offer',$participation->version(1,$w,$id),bin2hex(random_bytes(16)),$reason);
$resume=static fn(int $id)=>$participation->change(1,$w,$id,'resume',$participation->version(1,$w,$id),bin2hex(random_bytes(16)),'Synthetic decision to participate');
// Draft and active requests are closed atomically, independent of missing final files.
$pt=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$pv=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$pt));
$docs->store(1,$w,$pt,$pv,bin2hex(random_bytes(16)),'participation-original.txt','original','Synthetic prerequisite');
$pr1=$requests->create(1,$w,$pt,$pv,bin2hex(random_bytes(16)),1,'Draft request','','2026-12-01T12:30',[]);
$pr2=$requests->create(1,$w,$pt,$pv,bin2hex(random_bytes(16)),1,'Active request','','2026-12-01T12:30',[]);
$editable=$requests->editable(1,$w,$pt,$pr2);$requests->activate(1,$w,$pt,$pr2,$editable['expected'],bin2hex(random_bytes(16)));
$pv=$participation->version(1,$w,$pt);$pk=bin2hex(random_bytes(16));
$blocked(fn()=>$participation->change(1,$g,$pt,'not_offer',$pv,$pk,'Keine Kapazität.'),'Participation crossed tenant');
$blocked(fn()=>$participation->change(1,$w,$pt,'not_offer',str_repeat('0',64),$pk,'Keine Kapazität.'),'Stale stop accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$participation->change(1,$w,$pt,'not_offer',$pv,$pk,'Keine Kapazität.'),'Reader stopped participation');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec("CREATE TRIGGER reject_participation BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic participation audit failure'");
try{$participation->change(1,$w,$pt,'not_offer',$pv,$pk,'Keine Kapazität.');throw new RuntimeException('Stop audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_participation');
repairAssert($service->find(1,$w,$pt)['status_code']==='draft'&&$requests->conversation(1,$w,$pt,$pr2)['row']['status_code']==='internal_open','Partial stop after rollback');
$participation->change(1,$w,$pt,'not_offer',$pv,$pk," \u{00A0}Keine Kapazität. ");$participation->change(1,$w,$pt,'not_offer',$pv,$pk,'Keine Kapazität.');
$blocked(fn()=>$participation->change(1,$w,$pt,'not_offer',$pv,$pk,'Different'),'Changed stop replay accepted');
repairAssert($service->find(1,$w,$pt)['status_code']==='not_offered','Stop did not persist');
repairAssert($participation->history(1,$w,$pt)[0]['reason']==='Keine Kapazität.','Participation reason not persisted');
repairAssert(array_column($requests->listing(1,$w,$pt),'status_code')===['withdrawn','cancelled'],'Requests not closed');
$blocked(fn()=>$service->save(1,$w,$pt,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$pt)),bin2hex(random_bytes(16)),$data),'Generic edit reopened participation');
$blocked(fn()=>$participation->change(1,$w,$pt,'resume',$participation->version(1,$w,$pt),bin2hex(random_bytes(16)),''),'Resume without reason accepted');
$resume($pt);repairAssert($service->find(1,$w,$pt)['status_code']==='draft','Resume did not return to draft');
repairAssert(array_column($requests->listing(1,$w,$pt),'status_code')===['withdrawn','cancelled'],'Resume reactivated requests');
$blocked(fn()=>$participation->change(1,$w,$pt,'not_offer',$pv,bin2hex(random_bytes(16)),'Keine Kapazität.'),'Old cycle form accepted');
// Existing status dropdown uses the same complete side effects, and remains replay safe.
$editExpected=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$pt));$editKey=bin2hex(random_bytes(16));$stoppedData=$data;$stoppedData['status_code']='not_offered';
foreach([''," \t\n\u{00A0}",str_repeat('ä',1001),"bad\x00value","\xff"] as $invalidReason){
    try{$service->save(1,$w,$pt,1,$editExpected,$editKey,$stoppedData,statusReason: $invalidReason);throw new RuntimeException('Generic edit accepted invalid stop reason');}catch(InvalidArgumentException){}
    repairAssert($service->find(1,$w,$pt)['status_code']==='draft'&&count($participation->history(1,$w,$pt))===2,'Invalid reason changed edit or audit');
    $beforeCreate=(int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn();
    try{$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$stoppedData,statusReason: $invalidReason);throw new RuntimeException('Create accepted invalid stop reason');}catch(InvalidArgumentException){}
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===$beforeCreate,'Invalid reason left created tender');
}
$service->save(1,$w,$pt,1,$editExpected,$editKey,$stoppedData,statusReason: 'Keine Kapazität.');$service->save(1,$w,$pt,1,$editExpected,$editKey,$stoppedData,statusReason: 'Keine Kapazität.');
repairAssert(count($participation->history(1,$w,$pt))===3,'Dropdown stop not audited or replay duplicated');
$createdStopped=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$stoppedData,statusReason: '  Keine Kapazität.  ');
repairAssert($service->find(1,$w,$createdStopped)['status_code']==='not_offered'&&$participation->history(1,$w,$createdStopped)[0]['reason']==='Keine Kapazität.','Create stop reason not persisted');
// Exact retries of pre-deployment status forms retain their historical automatic reason.
$legacyStop=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$legacyStopExpected=$participation->version(1,$w,$legacyStop);$legacyStopKey=bin2hex(random_bytes(16));
$participation->change(1,$w,$legacyStop,'not_offer',$legacyStopExpected,$legacyStopKey,'Status auf Nicht angeboten gesetzt.');
(new App\Tenancy\TenantTenderStatus($pdo))->change(1,$w,$legacyStop,'not_offered',$legacyStopExpected,$legacyStopKey);
repairAssert(count($participation->history(1,$w,$legacyStop))===1,'Legacy status replay duplicated audit');
// Global sysadmin works without membership; locking/revocation still applies inside writes.
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$sysExpected=$participation->version(99,$w,$pt);$sysKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$participation->change(99,$w,$pt,'resume',$sysExpected,$sysKey,'Test'),'Inactive sysadmin resumed');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$participation->change(99,$w,$pt,'resume',$sysExpected,$sysKey,'Test'),'Revoked sysadmin resumed');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$participation->change(99,$w,$pt,'resume',$sysExpected,$sysKey,'Test');$participation->change(99,$w,$pt,'resume',$sysExpected,$sysKey,'Test');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
// The new mandatory reason does not replace authorization, including global sysadmin live checks.
$sysStop=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$sysStopExpected=$participation->version(99,$w,$sysStop);$sysStopKey=bin2hex(random_bytes(16));
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$participation->change(99,$w,$sysStop,'not_offer',$sysStopExpected,$sysStopKey,'Keine Kapazität.'),'Locked sysadmin stopped participation');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$participation->change(99,$w,$sysStop,'not_offer',$sysStopExpected,$sysStopKey,'Keine Kapazität.'),'Revoked sysadmin stopped participation');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$participation->change(99,$w,$sysStop,'not_offer',$sysStopExpected,$sysStopKey,'Keine Kapazität.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
repairAssert($participation->history(1,$w,$sysStop)[0]['reason']==='Keine Kapazität.','Sysadmin stop reason not persisted');
// Pending, approved, unreviewed, submitted, won/lost and legacy states all allow stopping.
foreach(['pending','approved','prepared','submitted','won','lost','done','cancelled','approval'] as $state){
 [$id,$round]=$createApprovedTender('participation-'.$state);
 if($state==='pending'){$reopen->reopen(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'Test');$round=$approval->request(1,$w,$id,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'any',[1]);}
 if($state==='prepared'){$reopen->reopen(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'Test');$round=$approval->confirmNoApproval(1,$w,$id,$approval->version(1,$w,$id),bin2hex(random_bytes(16)));}
 $oldLink=null;if(in_array($state,['approved','prepared'],true))$oldLink=$publicLinks->create(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),1,14);
 if(in_array($state,['submitted','won','lost'],true)){
  $receipt=$submissionService->record(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'portal','Synthetic portal','Participation receipt','','2026-10-01T10:00');
  if($state!=='submitted'){$outcome=$resultService->record(1,$w,$id,$receipt,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),$state,'Participation result','Test','','2026-10-01T10:00');$archiveService->create(1,$w,$id,$outcome,$approval->version(1,$w,$id),bin2hex(random_bytes(16)));}
 }
 if(in_array($state,['done','cancelled'],true))$pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$state,$id]);
 $evidenceBefore=[];foreach(['tenant_tender_approvals','tenant_tender_submissions','tenant_tender_results','tenant_tender_archives'] as $table)$evidenceBefore[$table]=$pdo->query('SELECT * FROM '.$table.' WHERE tender_id='.$id)->fetchAll();
 $decisionsBefore=$pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$round)->fetchAll();
 $stop($id);repairAssert($approval->current(1,$w,$id)['status']==='stopped','Old round not closed');
 repairAssert($approval->submissionRound(1,$w,$id)===null&&$submissionService->current(1,$w,$id)===null&&$resultService->current(1,$w,$id)===null,'Closed cycle remains active');
 $blocked(fn()=>$approval->confirmNoApproval(1,$w,$id,$approval->version(1,$w,$id),bin2hex(random_bytes(16))),'Stopped cycle confirmed');
 if($state==='pending')$blocked(fn()=>$approval->decide(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'approved',''),'Ended pending round decided');
 $resume($id);
 if($oldLink)$blocked(fn()=>$publicLinks->publicAccess($oldLink['id'],$oldLink['token'],'download','weconnect.wenzel-logistics.com'),'Old link revived');
 $fresh=$approval->confirmNoApproval(1,$w,$id,$approval->version(1,$w,$id),bin2hex(random_bytes(16)));
 repairAssert($fresh!==$round,'New cycle reused round');
 $blocked(fn()=>$approval->packageDownload(1,$w,$id,$round),'Old round package revived');
 foreach($evidenceBefore as $table=>$before){$current=$pdo->query('SELECT * FROM '.$table.' WHERE tender_id='.$id.($table==='tenant_tender_approvals'?' AND id<>'.$fresh:''))->fetchAll();repairAssert($before===$current,'Participation modified '.$table.' evidence');}
 repairAssert($pdo->query('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id='.$round)->fetchAll()===$decisionsBefore,'Stop rewrote reviewer decisions');
 $newReceipt=$submissionService->record(1,$w,$id,$fresh,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'portal','Synthetic portal','New participation receipt','','2026-10-01T10:00');
 repairAssert((int)$submissionService->current(1,$w,$id)['id']===$newReceipt,'Current submission uses old cycle');
 if(in_array($state,['submitted','won','lost'],true))repairAssert(count($participation->evidence(1,$w,$id,$root)['submissions'])===1,'Historical receipt hidden');
}
// Legacy not-offered rows gain an audited closure before they can resume.
[$legacyStopped,$legacyRound]=$createApprovedTender('legacy-not-offered');
$legacyLink=$publicLinks->create(1,$w,$legacyStopped,$legacyRound,$approval->version(1,$w,$legacyStopped),bin2hex(random_bytes(16)),1,14);
$pdo->prepare("UPDATE tenders SET status_code='not_offered' WHERE id=?")->execute([$legacyStopped]);
$resume($legacyStopped);
repairAssert($approval->current(1,$w,$legacyStopped)['status']==='stopped','Legacy resume revived old approval');
$blocked(fn()=>$publicLinks->publicAccess($legacyLink['id'],$legacyLink['token'],'download','weconnect.wenzel-logistics.com'),'Legacy resume revived link');
// Stopping while a transport is in flight keeps the real receipt and never resets the status.
[$flightTender,$flightRound]=$createApprovedTender('stop-during-send');
$flightTransport=new class($stop,$flightTender) implements App\Services\MailTransport {public function __construct(private $stop,private int $id){}public function send(App\Services\MailMessage $m):bool{($this->stop)($this->id);return true;}};
$flightDelivery=new App\Tenancy\TenantTenderDelivery($pdo,$root,$flightTransport);
repairAssert($flightDelivery->send(1,$w,$flightTender,$flightRound,$approval->version(1,$w,$flightTender),bin2hex(random_bytes(16)),1,'Synthetic in-flight stop','Synthetic message {download.url}')==='sent','Late receipt lost');
repairAssert($service->find(1,$w,$flightTender)['status_code']==='not_offered'&&count($participation->evidence(1,$w,$flightTender,$root)['submissions'])===1,'Late send reopened participation or lost evidence');
$resume($flightTender);
[$uncertainTender,$uncertainRound]=$createApprovedTender('uncertain-stop');
$uncertainTransport=new class implements App\Services\MailTransport {public function send(App\Services\MailMessage $m):bool{return false;}};
$uncertainDelivery=new App\Tenancy\TenantTenderDelivery($pdo,$root,$uncertainTransport);
$uncertainDelivery->send(1,$w,$uncertainTender,$uncertainRound,$approval->version(1,$w,$uncertainTender),bin2hex(random_bytes(16)),1,'Synthetic uncertain','Synthetic message {download.url}');
$stop($uncertainTender);$blocked(fn()=>$resume($uncertainTender),'Uncertain send allowed new participation');
$deliveryId=(int)$uncertainDelivery->history(1,$w,$uncertainTender)[0]['id'];
repairAssert($uncertainDelivery->reconcile(1,$w,$uncertainTender,$deliveryId,'confirmed_sent','Synthetic external evidence',bin2hex(random_bytes(16)))==='sent','Stopped send could not be clarified');
repairAssert($service->find(1,$w,$uncertainTender)['status_code']==='not_offered','Reconciliation revived participation');$resume($uncertainTender);
echo "Tender participation: all stages, atomic request/link closure, immutable evidence, resume/reapproval/new submission, rights/sysadmin revocation, dropdown parity, replay, rollback, stale cycles and concurrent/uncertain send passed.\n";
