<?php
require __DIR__.'/OfferBlockRemovalReference.php';
$blockRemover=new App\Tenancy\TenantOfferBlockRemoval($pdo);
$setupRemoval=static function(string $case='ordinary')use($pdo,$setupStructure):int{
    $_ENV['OFFER_SERVICE_GROUPS']='1';$setupStructure('ordinary');
    $pdo->exec('UPDATE offer_block_instances i JOIN offer_blocks b ON b.id=i.block_id SET i.block_code=b.code WHERE i.offer_id=9910');
    $id=99209;
    if(in_array($case,['legacy-empty','last-legacy','legacy-assigned'],true))$id=99201;
    if($case==='last-legacy')$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=99203');
    if($case==='legacy-assigned')$pdo->exec('UPDATE offer_block_instances SET service_group_id=99201,structure_parent_id=99201,service_group_order=30 WHERE id=99202');
    if(in_array($case,['managed','assigned-child','assigned-terms'],true)){
        $pdo->exec("UPDATE offer_block_instances SET service_group_kind='warehouse',service_group_order=20 WHERE id=99203");
        $id=match($case){'managed'=>99203,'assigned-child'=>99202,default=>99206};
        if($case!=='managed')$pdo->exec('UPDATE offer_block_instances SET service_group_id=99203,structure_parent_id=99203,service_group_order=30,service_group_terms='.($case==='assigned-terms'?1:0).' WHERE id='.$id);
    }
    if(str_starts_with($case,'contact-')){
        $id=99208;
        $code=match($case){'contact-booking'=>'wenzel.booking_contact_placeholder','contact-company'=>'wenzel.contact_placeholder',default=>'wenzel.contact_persons_placeholder'};
        $pdo->prepare('UPDATE offer_block_instances SET block_code=?,data_json=? WHERE id=99208')->execute([$code,'{"placeholder_source":"company_contact","keep":"historic"}']);
        $pdo->exec("UPDATE offer_block_instances SET data_json='{\"contact_child_ids\":[99208,99209,99208,0],\"contact_child_suppressed_sources\":[\"booking_contact\"],\"keep\":\"historic\"}' WHERE id=99207");
        if($case==='contact-malformed')$pdo->exec("UPDATE offer_block_instances SET data_json='not-json' WHERE id=99207");
        if($case==='contact-no-group')$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=99207');
        if($case==='contact-latest')$pdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,title,content,data_json,is_enabled) SELECT 99211,offer_id,block_id,block_code,title,content,data_json,1 FROM offer_block_instances WHERE id=99207");
    }
    if($case==='disabled')$id=99210;
    if($case==='group-feature-off')$_ENV['OFFER_SERVICE_GROUPS']='0';
    $pdo->exec("DELETE FROM offer_service_group_events WHERE offer_id=9910;DELETE FROM audit_logs WHERE event_type='offer.block.removed' AND entity_id='9910';DELETE FROM change_logs");
    return $id;
};
$runBlockRemoval=static function(int $id,?string $revision=null,int $actor=1,?int $tenant=null)use($pdo,$w,$blockRemover,$writer):array{
    $GLOBALS['group_forbid_global_pdo']=true;GroupMutationTestPdo::$forbidDdl=true;
    try{return $blockRemover->remove($actor,$tenant??$w,9910,$revision??App\Services\OfferServiceGroupService::revision($writer->rows(9910)),$id,'192.0.2.42','Synthetic removal');}
    finally{$GLOBALS['group_forbid_global_pdo']=false;GroupMutationTestPdo::$forbidDdl=false;}
};
$cases=['ordinary','legacy-empty','last-legacy','legacy-assigned','managed','assigned-child','assigned-terms','contact-persons','contact-booking','contact-company','contact-malformed','contact-no-group','contact-latest','disabled','group-feature-off'];
foreach($cases as $case){
    $id=$setupRemoval($case);$_ENV['TENANT_OFFER_READS']='0';$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
    try{
        $expectedResult=App\Services\OfferBlockRemovalReference::remove($pdo,1,9910,$id);
        $pdo->exec("UPDATE audit_logs SET ip_address='192.0.2.42',user_agent='Synthetic removal' WHERE event_type='offer.block.removed' AND entity_id='9910'");
        $expected=$removalState();
        if($out=getenv('BLOCK_REMOVAL_VISUAL_DIR')){if(!is_dir($out))mkdir($out,0700,true);file_put_contents($out.'/'.$case.'-before.json',json_encode($expected['rows'],JSON_THROW_ON_ERROR));}
    }finally{$_ENV['TENANT_OFFER_READS']='1';$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');}
    $id=$setupRemoval($case);$catalog=$introCatalogState();$result=$runBlockRemoval($id);
    repairAssert($result===$expectedResult&&$removalState()===$expected,'Full remove-block mismatch: '.$case);
    repairAssert($introCatalogState()===$catalog&&!$pdo->inTransaction(),'Removal changed catalog or retained transaction: '.$case);
    if($out=getenv('BLOCK_REMOVAL_VISUAL_DIR'))file_put_contents($out.'/'.$case.'-after.json',json_encode($removalState()['rows'],JSON_THROW_ON_ERROR));
}
$id=$setupRemoval();
$rejectRemoval(fn()=>$runBlockRemoval($id,str_repeat('0',64)),'Stale ordinary block removal committed');
$rejectRemoval(fn()=>$runBlockRemoval($id,null,1,$g),'Foreign tenant block removal committed');
$rejectRemoval(fn()=>$runBlockRemoval(170200),'Foreign instance removal committed');
$rejectRemoval(fn()=>$runBlockRemoval(999999),'Missing instance removal committed');
$setGroupRight(0);$rejectRemoval(fn()=>$runBlockRemoval($id),'Missing edit grant bypassed');
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90);UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$runBlockRemoval($id);$id=$setupRemoval();
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectRemoval(fn()=>$runBlockRemoval($id),'Locked Sysadmin bypassed');
$pdo->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1 AND role_id=90");$rejectRemoval(fn()=>$runBlockRemoval($id),'Revoked Sysadmin bypassed');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9910");$rejectRemoval(fn()=>$runBlockRemoval($id),'Delivery lock bypassed');
$id=$setupRemoval();$revision=App\Services\OfferServiceGroupService::revision($writer->rows(9910));$runBlockRemoval($id,$revision);$rejectRemoval(fn()=>$runBlockRemoval($id,$revision),'Stale replay accepted');
foreach(['mutation','marker','structure','audit','revocation'] as $fault){
    $id=$setupRemoval('contact-persons');
    $trigger=match($fault){
        'mutation'=>"CREATE TRIGGER block_remove_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99208 AND NEW.is_enabled=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic removal failure'; END IF; END",
        'marker'=>"CREATE TRIGGER block_remove_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99207 AND NEW.data_json<>OLD.data_json THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic marker failure'; END IF; END",
        'structure'=>"CREATE TRIGGER block_remove_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99206 AND NEW.display_number='' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic structure failure'; END IF; END",
        'audit'=>"CREATE TRIGGER block_remove_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'",
        'revocation'=>"CREATE TRIGGER block_remove_failure AFTER UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99208 AND NEW.is_enabled=0 THEN UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'; END IF; END",
    };
    $pdo->exec($trigger);try{$rejectRemoval(fn()=>$runBlockRemoval($id),'Non-atomic general removal: '.$fault);}finally{$pdo->exec('DROP TRIGGER block_remove_failure');}
}
$id=$setupRemoval();$_ENV['TENANT_OFFER_READS']='0';$rejectRemoval(fn()=>$runBlockRemoval($id),'Technical disable bypassed');$_ENV['TENANT_OFFER_READS']='1';
$pdo->beginTransaction();try{try{$runBlockRemoval($id);throw new RuntimeException('Ambient transaction accepted');}catch(LogicException){}repairAssert($pdo->inTransaction(),'Caller transaction lost');}finally{$pdo->rollBack();}
// Production wrapper: no global fallback, compact activity and full rollback.
$real=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$real->exec('SET timestamp=1791882000');$realWriter=new App\Tenancy\TenantOfferBlockRemoval($real);
foreach([false,true] as $fail){
    $id=$setupRemoval('contact-persons');$before=$removalState();$revision=App\Services\OfferServiceGroupService::revision($writer->rows(9910));
    if($fail)$pdo->exec("CREATE TRIGGER block_remove_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    $failed=false;$GLOBALS['group_forbid_global_pdo']=true;
    try{$realWriter->remove(1,$w,9910,$revision,$id);}catch(PDOException $e){$failed=true;}finally{$GLOBALS['group_forbid_global_pdo']=false;if($fail)$pdo->exec('DROP TRIGGER block_remove_failure');}
    $logs=$pdo->query('SELECT * FROM change_logs')->fetchAll();
    repairAssert($failed===$fail && !$real->inTransaction(),'Real PDO removal status wrong');
    if($fail)repairAssert($before===$removalState()&&$logs===[],'Real PDO removal rollback incomplete');
    else {repairAssert(count($logs)>0,'Real PDO removal activity missing');foreach($logs as $row)repairAssert((int)$row['user_id']===1&&$row['before_data']===null&&$row['after_data']===null,'Real PDO compact actor log changed');}
}
$real=null;
echo 'Block removal: '.count($cases)." exact deployed branch comparisons, tenant/actor/Sysadmin/locks/version/replay boundaries, five atomic faults and actual AuditedPDO logging/rollback passed.\n";
// A concurrent commit in the dispatch gap must survive and invalidate the delegated write.
final class BlockRemovalDispatchPdo extends PDO {
    public ?Closure $afterRollback=null;
    public function rollBack():bool {
        $result=parent::rollBack();
        if($this->afterRollback){$callback=$this->afterRollback;$this->afterRollback=null;$callback();}
        return $result;
    }
}
$dispatchPdo=new BlockRemovalDispatchPdo('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$dispatchWriter=new App\Tenancy\TenantOfferBlockRemoval($dispatchPdo);
foreach(['version','rights','account'] as $change){
    $id=$setupRemoval('legacy-assigned');$revision=App\Services\OfferServiceGroupService::revision($writer->rows(9910));$expected=null;
    $dispatchPdo->afterRollback=static function()use($change,$pdo,$w,&$expected,$removalState):void{
        if($change==='version')$pdo->exec("UPDATE offer_block_instances SET content='Concurrent saved content' WHERE id=99202");
        if($change==='rights')$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
        if($change==='account')$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
        $expected=$removalState();
    };
    $failed=false;
    try{$dispatchWriter->remove(1,$w,9910,$revision,$id);}catch(DomainException){$failed=true;}
    repairAssert($failed&&$expected!==null&&$removalState()===$expected&&!$dispatchPdo->inTransaction(),'Dispatch gap overwrote concurrent '.$change);
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");$setGroupRight(1);
}
$dispatchPdo=null;
echo "Block removal dispatch: second-connection version, permission and account changes preserved; delegated writer rechecks original revision and current authority.\n";
