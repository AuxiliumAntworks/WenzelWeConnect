<?php
declare(strict_types=1);

// Called by the guarded, synthetic MariaDB read test. Deliberately omit FKs here
// to prove read isolation even for incorrectly imported child rows.
$legacyLogs = $result['logs'];
$legacyMail = $result['mailLogs'];
$pdo->exec('CREATE TABLE tenant_offer_workflow_audit(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT,offer_id INT,actor_id INT,action_code VARCHAR(60),request_key CHAR(32),before_values LONGTEXT,after_values LONGTEXT,created_at DATETIME)');
$pdo->exec('CREATE TABLE tenant_offer_approval_notifications(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT,offer_id INT,recipient VARCHAR(254),subject VARCHAR(255),status VARCHAR(30),error_message VARCHAR(1000),created_at DATETIME(6))');
$auditInsert = $pdo->prepare('INSERT INTO tenant_offer_workflow_audit VALUES(?,?,?,?,?,?,?,?,?)');
$approval = static fn(int $id, int $contact, string $status='pending', ?int $actor=null): array => [
    'id'=>$id,'offer_id'=>1,'approver_contact_id'=>$contact,'status'=>$status,'decided_by_user_id'=>$actor,
];
$state = static fn(array $approvals, string $status, string $note, string $outcome): array => [
    'offer'=>['id'=>1,'tenant_id'=>$w,'approval_status'=>$status,'approval_note'=>$note],
    'approvals'=>$approvals,'outcome'=>$outcome,
];
$addAudit = static function(int $id,string $action,array|string $before,array|string $after,int $actor=1,?int $tenant=null,int $offer=1,string $time='2026-10-02 12:00:00')use($auditInsert,$w):void {
    $auditInsert->execute([$id,$tenant??$w,$offer,$actor,'approval.'.$action,str_pad((string)$id,32,'0'),
        is_array($before)?json_encode($before,JSON_THROW_ON_ERROR):$before,
        is_array($after)?json_encode($after,JSON_THROW_ON_ERROR):$after,$time]);
};
$empty = $state([], 'not_requested', '', '');
$pending = $state([$approval(101,10),$approval(102,20)],'requested','Initial note','requested');
$partial = $state([$approval(101,10,'approved',2),$approval(102,20)],'requested','Partial note','partial');
$final = $state([$approval(101,10,'approved',2),$approval(102,20,'approved',1)],'approved','Final note','approved');
$addAudit(1,'request',$empty,$pending);
$addAudit(2,'approve',$pending,$partial,2);
$addAudit(3,'approve',$partial,$final);
$sysadmin = $state([$approval(201,10,'not_required'),$approval(202,20,'not_required')], 'rejected', 'Override note','rejected');
$sysadmin['decision_authority']='global_sysadmin';
$secondRound = $state([$approval(201,10),$approval(202,20)],'requested','Second round','requested');
$addAudit(4,'request',$final,$secondRound);
$addAudit(5,'reject',$secondRound,$sysadmin,3);
$partialReject=$state([$approval(201,10,'rejected',2),$approval(202,20)],'requested','Partial reject','partial');
$addAudit(6,'reject',$secondRound,$partialReject,2);
$anyFinal=$state([$approval(201,10,'approved',2),$approval(202,20,'not_required')],'approved','Any final','approved');
$addAudit(7,'approve',$secondRound,$anyFinal,2);
$addAudit(8,'approve',$secondRound,'{');
$foreignPayload=$anyFinal;$foreignPayload['offer']['tenant_id']=$g;$foreignPayload['offer']['approval_note']='Foreign payload secret';
$addAudit(9,'approve',$secondRound,$foreignPayload,2);
$wrongActor=$anyFinal;$wrongActor['approvals'][0]['decided_by_user_id']=3;
$addAudit(10,'approve',$secondRound,$wrongActor,2);
$badShape=$anyFinal;$badShape['approvals'][0]['id']=[];
$addAudit(11,'approve',$secondRound,$badShape,2);
$foreignChild=$pending;$foreignChild['approvals'][0]['offer_id']=4;
$addAudit(12,'request',$empty,$foreignChild);
$addAudit(80,'request',$empty,$pending,1,$g,1); // Wrong row tenant, correct offer id.
$addAudit(81,'request',$empty,$pending,1,$w,4); // Wrong parent offer.
$addAudit(82,'request',$empty,$pending,1,$w,6); // Hidden parent.
$addAudit(83,'unrelated',$empty,$pending); // Not an approval event we can project.
$notify=$pdo->prepare('INSERT INTO tenant_offer_approval_notifications VALUES(?,?,?,?,?,?,?,?)');
foreach(['pending','sending','sent','uncertain','failed','skipped','blocked'] as $index=>$status){
    $notify->execute([$index+1,$w,1,'recorded-'.$index.'@example.invalid','Approval '.$index,$status,'Recorded detail '.$index,'2026-10-02 12:00:00.00000'.$index]);
}
$notify->execute([80,$g,1,'foreign@example.invalid','Wrong tenant','sent',null,'2026-10-03 12:00:00']);
$notify->execute([81,$w,4,'foreign@example.invalid','Wrong offer','sent',null,'2026-10-03 12:00:00']);
// Same second as legacy rows: no fabricated precision, and no deduplication by id.
$notify->execute([22,$w,1,'historic@example.invalid','Same second','sent',null,'2026-09-10 12:30:00.000000']);
$historySnapshot=static function()use($pdo):string {
    return hash('sha256',json_encode([$pdo->query('SELECT * FROM tenant_offer_workflow_audit ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_offer_approval_notifications ORDER BY id')->fetchAll()],JSON_THROW_ON_ERROR));
};
$historyBefore=$historySnapshot();
$history=$read();
repairAssert(count($history['logs'])===15,'Missing historical rounds or extra foreign events');
repairAssert($history['logs'][14]===$legacyLogs[0],'Legacy audit changed');
$byId=[];foreach($history['logs'] as $log){if(($log['source']??'')==='tenant_offer_workflow_audit')$byId[$log['id']][]=$log;}
repairAssert(array_column($byId[1],'responsible_contact_id')===[10,20] && array_column($byId[4],'responsible_contact_id')===[10,20],'Request contacts lost across rounds');
repairAssert($byId[1][0]['responsible_name']==='Anna Historical' && $byId[1][1]['responsible_name']==='Zora Historical','Historical contacts were inferred from current assignment');
repairAssert($byId[2][0]['action']==='approved_partial' && $byId[2][0]['user_id']===2 && $byId[2][0]['responsible_contact_id']===10 && $byId[2][0]['note']==='Partial note','Partial approval/actor wrong');
repairAssert($byId[3][0]['action']==='approved' && $byId[3][0]['responsible_contact_id']===20,'Final approval wrong');
repairAssert($byId[5][0]['action']==='rejected' && $byId[5][0]['user_id']===3 && $byId[5][0]['responsible_contact_id']===null && $byId[5][0]['decision_authority']==='global_sysadmin' && str_contains($byId[5][0]['note'],'globaler Sysadmin'),'Sysadmin approval fabricated a reviewer or lost authority');
repairAssert($byId[6][0]['action']==='rejected_partial' && $byId[7][0]['action']==='approved','Partial rejection or any-mode final wrong');
foreach([8,9,10,11,12] as $bad){repairAssert(count($byId[$bad])===1 && $byId[$bad][0]['history_incomplete']===true && $byId[$bad][0]['responsible_contact_id']===null,'Corrupt evidence invented a decision');}
repairAssert(!str_contains(json_encode($history),'Foreign payload secret'),'Mismatched snapshot exposed foreign note');
repairAssert(count($history['mailLogs'])===20,'Combined mail limit wrong');
repairAssert(array_column(array_slice($history['mailLogs'],0,7),'status')===['blocked','skipped','failed','uncertain','sent','sending','pending'],'Mail states were rewritten or microsecond ordering lost');
repairAssert($history['mailLogs'][7]['source']==='tenant_offer_approval_notifications' && $history['mailLogs'][8]===$legacyMail[0],'Timestamp/id collision removed or changed legacy mail');
repairAssert($history['mailLogs'][0]['to_email']==='recorded-6@example.invalid' && $history['mailLogs'][0]['error_message']==='Recorded detail 6','Stored mail evidence changed');
repairAssert($historySnapshot()===$historyBefore,'Read modified audit or notifications');
repairAssert($read(2)['logs']===[] && $read(2)['mailLogs']===[],'History leaked into another visible offer');
repairAssert($snapshot()===$before,'History projection changed historical business rows');
echo "PASS: mixed approval history, old/new rounds, partial/final decisions, explicit Sysadmin, damaged snapshots, child tenant/offer boundaries, original mail evidence, deterministic combined limit and read-only access.\n";
