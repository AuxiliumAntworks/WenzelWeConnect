<?php
use App\Services\OfferServiceGroupService as GroupWriter;
// Complete branch comparison against frozen server group + structure implementations.
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),message TEXT,new_data LONGTEXT,created_at DATETIME)');
$pdo->exec('SET timestamp=1791882000');
$prepareRemoval=static function(string $case='ordinary')use($pdo,$setupStructure):void{
    $setupStructure(in_array($case,['foreign-parent','manual-ranks','orphan-additional'],true)?$case:'ordinary');
    $pdo->exec("UPDATE offer_block_instances SET block_code='logistics.services' WHERE offer_id=9910 AND block_id=9920");
    $pdo->exec("UPDATE offer_block_instances SET service_group_id=99201,service_group_order=30,service_group_terms=0,structure_parent_id=99201 WHERE id=99202");
    if($case==='last-heading')$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=99203');
    if($case==='managed-remains')$pdo->exec("UPDATE offer_block_instances SET service_group_kind='warehouse',service_group_order=20 WHERE id=99203");
    if($case==='disabled-child')$pdo->exec('UPDATE offer_block_instances SET service_group_id=99201,service_group_order=40,service_group_terms=1,structure_parent_id=99201 WHERE id=99210');
    if($case==='contact-marker'){
        $pdo->exec("UPDATE offer_block_instances SET group_code='contact_persons',title='Wenzel Kontakt' WHERE id=99201");
        $pdo->exec("UPDATE offer_block_instances SET block_code='wenzel.contact_group',data_json='{\"contact_child_ids\":[99201,99208],\"keep\":\"unchanged\"}' WHERE id=99207");
    }
    $pdo->exec("DELETE FROM offer_service_group_events WHERE offer_id=9910; DELETE FROM audit_logs WHERE event_type='offer.block.removed' AND entity_id='9910'");
};
$removalState=static fn():array=>[
    'rows'=>$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(),
    'events'=>$pdo->query('SELECT offer_id,actor_id,action,details_json,created_at FROM offer_service_group_events WHERE offer_id=9910 ORDER BY id')->fetchAll(),
    'audit'=>$pdo->query("SELECT user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at FROM audit_logs WHERE event_type='offer.block.removed' AND entity_id='9910' ORDER BY id")->fetchAll(),
];
$runRemoval=static function(?string $revision=null,int $actor=1,?int $tenant=null,int $offer=9910,int $group=99201)use($pdo,$writer,$w):array{
    $GLOBALS['group_forbid_global_pdo']=true;GroupMutationTestPdo::$forbidDdl=true;
    try{return $writer->removeLegacyForTenant($actor,$tenant??$w,$offer,$revision??GroupWriter::revision($writer->rows($offer)),$group,'192.0.2.42','Synthetic removal');}
    finally{$GLOBALS['group_forbid_global_pdo']=false;GroupMutationTestPdo::$forbidDdl=false;}
};
$comparisonCount=0;
foreach(['ordinary','last-heading','managed-remains','disabled-child','foreign-parent','manual-ranks','contact-marker'] as $case){
    $prepareRemoval($case);
    $removed=$pdo->query('SELECT * FROM offer_block_instances WHERE id=99201')->fetch();
    $_ENV['TENANT_OFFER_READS']='0';$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
    try{
        $reference->mutate(1,9910,GroupWriter::revision($writer->rows(9910)),'remove_legacy',['group_id'=>99201]);
        if($case==='contact-marker'){
            // Expected current route marker using the same pure source normalization.
            $block=$pdo->query('SELECT * FROM offer_block_instances WHERE id=99207')->fetch();$data=json_decode($block['data_json'],true);
            $data['editor']='contact_group';$data['loaded_from_block']=true;$data['contact_child_ids']=[99208];$data['contact_child_ids_touched']=true;
            $source=App\Services\OfferContactBlockService::placeholderSource($removed,App\Services\OfferBlockDataService::effectiveInstanceData($removed));
            $data['contact_child_suppressed_sources']=$source!==''?[$source]:[];
            $pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_at=NOW() WHERE id=99207')->execute([json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        }
        App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);
        App\Core\Audit::log('offer.block.removed',1,'offer','9910',['instance_id'=>99201,'block_code'=>'logistics.services']);
        // The real logger reads these request fields; normalize metadata in the expected row.
        $pdo->exec("UPDATE audit_logs SET ip_address='192.0.2.42',user_agent='Synthetic removal' WHERE event_type='offer.block.removed' AND entity_id='9910'");
        $expected=$removalState();
        if($visual=getenv('LEGACY_REMOVAL_VISUAL_DIR')){if(!is_dir($visual))mkdir($visual,0700,true);file_put_contents($visual.'/'.$case.'-before.json',json_encode($expected['rows'],JSON_THROW_ON_ERROR));}
    }finally{$_ENV['TENANT_OFFER_READS']='1';$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');}
    $prepareRemoval($case);$catalog=$introCatalogState();$result=$runRemoval();
    repairAssert($result===['group_id'=>99201]&&$removalState()===$expected,'Complete legacy remove branch mismatch: '.$case);
    if($visual=getenv('LEGACY_REMOVAL_VISUAL_DIR'))file_put_contents($visual.'/'.$case.'-after.json',json_encode($removalState()['rows'],JSON_THROW_ON_ERROR));
    repairAssert($introCatalogState()===$catalog&&!$pdo->inTransaction(),'Removal touched globals or retained transaction');$comparisonCount++;
}
$rejectRemoval=static function(callable $fn,string $message)use($removalState,$pdo):void{
    $before=$removalState();$failed=false;
    try{$fn();}catch(DomainException|PDOException|LogicException $e){$failed=true;}
    repairAssert($failed&&$removalState()===$before&&!$pdo->inTransaction(),$message);
};
$prepareRemoval();
$rejectRemoval(fn()=>$runRemoval(str_repeat('0',64)),'Stale removal committed');
$rejectRemoval(fn()=>$runRemoval(null,1,$g),'Foreign tenant removed group');
$rejectRemoval(fn()=>$runRemoval(null,1,$w,9910,170200),'Foreign group removed');
$rejectRemoval(fn()=>$runRemoval(null,1,$w,9910,99203),'Unassigned legacy branch silently used');
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9910");$rejectRemoval(fn()=>$runRemoval(),'Existing lock bypassed');$prepareRemoval();
$setGroupRight(0);$rejectRemoval(fn()=>$runRemoval(),'Missing edit right bypassed');
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90);UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$runRemoval();$prepareRemoval();
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectRemoval(fn()=>$runRemoval(),'Locked Sysadmin allowed');
$pdo->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1 AND role_id=90");$rejectRemoval(fn()=>$runRemoval(),'Revoked Sysadmin allowed');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
foreach(['audit','structure','group-event','revocation'] as $fault){
    $prepareRemoval('contact-marker');
    if($fault==='audit')$pdo->exec("CREATE TRIGGER removal_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    if($fault==='structure')$pdo->exec("CREATE TRIGGER removal_structure_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF OLD.offer_id=9910 AND OLD.is_enabled=1 AND NEW.is_enabled=1 AND NEW.display_number='' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic structure failure'; END IF; END");
    if($fault==='group-event')GroupMutationTestPdo::$beforeEvent=static function():void{throw new DomainException('synthetic event failure');};
    if($fault==='revocation')GroupMutationTestPdo::$beforeEvent=static function(PDO $db)use($w):void{$db->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");};
    try{$rejectRemoval(fn()=>$runRemoval(),'Non-atomic '.$fault);}
    finally{GroupMutationTestPdo::$beforeEvent=null;if(in_array($fault,['audit','structure'],true))$pdo->exec('DROP TRIGGER removal_'.$fault.'_failure');}
}
// Explicit composition never commits the owner's transaction and rejects a missing one.
$prepareRemoval();$before=$removalState();$noTransaction=false;
try{(new App\Tenancy\TenantOfferAutomaticStructure($pdo))->applyInTransaction(1,$w,9910);}catch(LogicException $e){$noTransaction=true;}
repairAssert($noTransaction,'Structure accepted missing transaction');
$pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$pdo->beginTransaction();
(new App\Tenancy\TenantOfferAutomaticStructure($pdo))->applyInTransaction(1,$w,9910);
repairAssert($pdo->inTransaction(),'Composed structure committed owner transaction');$pdo->rollBack();repairAssert($removalState()===$before,'Owner rollback lost structure data');
echo "Legacy removal: $comparisonCount exact complete branch comparisons; historic/disabled/foreign content, numbering, contact marker, two events, rights/tenant/Sysadmin/lock/revision, four atomic failure cases and transaction ownership passed.\n";

// Exercise the real production statement wrapper on the same isolated synthetic database.
App\Core\Audit::ensureChangeLogStorage($pdo);
$audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$audited->exec('SET timestamp=1791882000');
$auditedWriter=new GroupWriter($audited);
$_SESSION['user_id']=1;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['REQUEST_URI']='/system/offers/remove-block?offer_id=9910&id=99201';
$prepareRemoval('contact-marker');$pdo->exec('DELETE FROM change_logs');
$GLOBALS['group_forbid_global_pdo']=true;
try{$auditedWriter->removeLegacyForTenant(1,$w,9910,GroupWriter::revision($auditedWriter->rows(9910)),99201);}finally{$GLOBALS['group_forbid_global_pdo']=false;}
$compact=$pdo->query('SELECT * FROM change_logs')->fetchAll();
repairAssert(count($compact)>0,'Real AuditedPDO lost compact logging');
foreach($compact as $entry)repairAssert((int)$entry['user_id']===1&&$entry['before_data']===null&&$entry['after_data']===null,'Compact logging changed actor or retained full snapshots');
$prepareRemoval('contact-marker');$pdo->exec('DELETE FROM change_logs');$before=$removalState();
$pdo->exec("CREATE TRIGGER removal_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$failed=false;
try{$auditedWriter->removeLegacyForTenant(1,$w,9910,GroupWriter::revision($auditedWriter->rows(9910)),99201);}catch(PDOException $e){$failed=true;}finally{$pdo->exec('DROP TRIGGER removal_audit_failure');}
repairAssert($failed&&$removalState()===$before&&(int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()===0&&!$audited->inTransaction(),'AuditedPDO rollback retained partial business or compact audit data');
$audited=null;
echo "Legacy removal real AuditedPDO: compact actor-only activity preserved, complete rollback includes activity records.\n";
