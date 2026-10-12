<?php
require __DIR__.'/OfferAutomaticStructureReference.php';
require_once dirname(__DIR__,2).'/app/Helpers/admin.php';
$_SESSION['user_id']=1;
$addColumns('offer_blocks',['default_display_number'=>'VARCHAR(40)','default_data_json'=>'LONGTEXT','default_text_align'=>'VARCHAR(20)']);
$addColumns('offer_block_instances',['structure_manual_order'=>'INT','structure_area'=>'VARCHAR(80)','structure_parent_id'=>'INT','display_number'=>'VARCHAR(40)']);
// Make the real reference finish its catalog defaults before ownership is frozen.
App\Services\OfferAutomaticStructureReference::rules(true);
$pdo->exec("INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'structure_rule',id,$w FROM offer_structure_rules");
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='structure_rule'");
$defs=[9920=>['logistics.services','logistics_group','logistics_container'],9921=>['warehouse.logistics','warehouse_logistics','warehouse_logistics'],9922=>['surcharge.additional_services','additional_services','road_additional'],9923=>['custom.terms','text','terms'],9924=>['wenzel.contact_group','contact_group','contact_container'],9925=>['wenzel.contact_persons_placeholder','contact_placeholder','contact_persons'],9926=>['intro.signature','intro_text','front'],9927=>['custom.general','text','general']];
foreach($defs as$id=>[$code,$kind,$area]){
 $pdo->prepare('INSERT INTO offer_blocks(id,name,code,block_type,config_json,structure_area_key,default_data_json) VALUES(?,?,?,?,?,?,?)')->execute([$id,$area,$code,$kind,json_encode(['editor'=>$kind]),$area,'{}']);
 $pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',$id,$w)");
}
$structure=new App\Tenancy\TenantOfferAutomaticStructure($pdo);
$setupStructure=static function(string $case)use($pdo):void{
 $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=9910');
 $pdo->exec("UPDATE offers SET status='draft',sent_at=NULL,approval_status='not_requested' WHERE id=9910");
 // Deliberate gaps, repeated groups, stale/cross-offer parent IDs and manual ranks.
 $rows=[[99200,9926,0,null,'{}'],[99201,9920,20,null,'{}'],[99202,9921,30,null,'{}'],[99203,9920,50,null,'{}'],[99204,9921,60,null,'{}'],[99205,9922,70,null,'{}'],[99206,9923,90,null,'{}'],[99207,9924,100,null,'{"contact_child_ids":[99208]}'],[99208,9925,110,null,'{}'],[99209,9927,120,null,'{}']];
 if($case==='explicit'){$rows[2][3]=99203;$rows[4][3]=99201;$rows[5][3]=99203;}
 if($case==='foreign-parent')$rows[2][3]=99105;
 if($case==='before-parents'){$rows[2][2]=5;$rows[4][2]=10;}
 if($case==='orphan-additional')$rows=array_values(array_filter($rows,fn($r)=>$r[1]!==9920));
 if($case==='manual-ranks'){$rows[1][2]=200;$rows[3][2]=15;}
 if($case==='legacy-children'){$rows[1][4]='{"logistics_child_ids":[99205]}';$rows[3][4]='{"logistics_child_ids":[99205]}';}
 $s=$pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,title,content,data_json,sort_order,document_sort_order,structure_manual_order,structure_parent_id,structure_area,group_code,display_number,is_enabled,edit_status,updated_by,updated_at) VALUES(?,9910,?,"KEEP TITLE","KEEP CONTENT",?,?,?,?,?,"general",NULL,"OLD",1,"open",NULL,NULL)');
 foreach($rows as[$id,$block,$rank,$parent,$data])$s->execute([$id,$block,$data,$rank,$rank,$rank,$parent]);
 $pdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_id,title,content,data_json,display_number,is_enabled) VALUES(99210,9910,9921,'Disabled','KEEP DISABLED','{}','KEEP',0)");
};
$readStructure=static fn():array=>$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('SET timestamp=1791378000');$structureComparisons=0;
foreach(['ordinary','explicit','foreign-parent','before-parents','orphan-additional','manual-ranks','legacy-children']as$case){
 $setupStructure($case);App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);$expected=$readStructure();
 $setupStructure($case);$catalog=$introCatalogState();$structure->apply(1,$w,9910);$actual=$readStructure();
 repairAssert($expected===$actual,'Structure reference mismatch: '.$case);
 repairAssert($catalog===$introCatalogState(),'Structure modified shared rules/catalog/grants: '.$case);
 $before=$readStructure();$structure->apply(1,$w,9910);repairAssert($readStructure()===$before,'Repeated structure changed ordering with frozen clock: '.$case);$structureComparisons++;
}
// Explicitly assigned inactive system rules keep their historical default instead of becoming 8500.
$pdo->exec("UPDATE offer_structure_rules SET is_active=0 WHERE area_key='terms'");
App\Services\OfferAutomaticStructureReference::rules(true);
$setupStructure('ordinary');App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);$expected=$readStructure();
$setupStructure('ordinary');$catalog=$introCatalogState();$structure->apply(1,$w,9910);
repairAssert($expected===$readStructure()&&$catalog===$introCatalogState(),'Inactive owned system rule lost legacy fallback');$structureComparisons++;
$pdo->exec("UPDATE offer_structure_rules SET is_active=1 WHERE area_key='terms'");App\Services\OfferAutomaticStructureReference::rules(true);
// Dirty catalog hierarchy and numbering gaps match legacy normalization without persisting catalog repairs.
$rawRules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$restoreRules=static function(array $rows)use($pdo):void{
 foreach($rows as $row){$id=$row['id'];unset($row['id']);$sql='UPDATE offer_structure_rules SET '.implode(',',array_map(fn($key)=>'`'.$key.'`=?',array_keys($row))).' WHERE id=?';$pdo->prepare($sql)->execute([...array_values($row),$id]);}
};
$pdo->exec("UPDATE offer_structure_rules SET parent_key='missing_parent',sort_order=995 WHERE area_key='terms'");
$pdo->exec("UPDATE offer_structure_rules SET numbering_enabled=0,sort_order=513 WHERE area_key='general'");
$dirtyRules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
App\Services\OfferAutomaticStructureReference::rules(true);$setupStructure('ordinary');App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);$expected=$readStructure();
$restoreRules($dirtyRules);$setupStructure('ordinary');$catalog=$introCatalogState();$structure->apply(1,$w,9910);
repairAssert($expected===$readStructure()&&$catalog===$introCatalogState(),'In-memory hierarchy/order normalization drift');$structureComparisons++;
$restoreRules($rawRules);App\Services\OfferAutomaticStructureReference::rules(true);
// Confirmed global rules retain identical numbering independently of legacy owner/grants.
$ruleId=(int)$pdo->query("SELECT id FROM offer_structure_rules WHERE area_key='terms'")->fetchColumn();
$setupStructure('ordinary');$before=$readStructure();$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='structure_rule' AND resource_id=$ruleId");
try{
 $structure->apply(1,$w,9910);$globalResult=$readStructure();repairAssert($before!==$globalResult,'Global structure rule hidden by legacy owner');
 $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('structure_rule',$ruleId,$w,1,NOW())");$structure->apply(1,$w,9910);
 $pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='structure_rule' AND resource_id=$ruleId AND tenant_id=$w");
 $setupStructure('ordinary');$before=$readStructure();$structure->apply(1,$w,9910);repairAssert($readStructure()===$globalResult,'Legacy grant removal changed global structure');
}finally{$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='structure_rule' AND resource_id=$ruleId");}
$setupStructure('ordinary');$before=$readStructure();
foreach([fn()=>$structure->apply(1,$g,9910),fn()=>$structure->apply(1,$w,9911)]as$call)$fails($call);
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");$fails(fn()=>$structure->apply(1,$w,9910));repairAssert($before===$readStructure(),'Read-only or foreign context persisted structure');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{
 $structure->apply(1,$w,9910);repairAssert($readStructure()!==$before,'Sysadmin without membership was blocked');
 $setupStructure('ordinary');$before=$readStructure();$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$structure->apply(1,$w,9910));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$structure->apply(1,$w,9910));repairAssert($before===$readStructure(),'Account/role revocation changed structure');
}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");}
foreach(['sent','accepted','review']as$status){$setupStructure('ordinary');$pdo->prepare('UPDATE offers SET status=? WHERE id=9910')->execute([$status]);$before=$readStructure();$locked=App\Services\OfferEditLockService::isLocked($pdo->query('SELECT * FROM offers WHERE id=9910')->fetch());$structure->apply(1,$w,9910);repairAssert($locked?($before===$readStructure()):($before!==$readStructure()),'Structure lock behavior changed: '.$status);}
$setupStructure('ordinary');$before=$readStructure();
$pdo->exec("CREATE TRIGGER structure_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99206 AND NEW.sort_order<>OLD.sort_order THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic structure failure'; END IF; END");
try{try{$structure->apply(1,$w,9910);throw new RuntimeException('Structure failure not raised');}catch(PDOException){}}finally{$pdo->exec('DROP TRIGGER structure_failure');}
repairAssert($before===$readStructure(),'Structure failure left repaired parents, cleared numbers or partial order');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='block' AND resource_id=9921");
try{
 $structure->apply(1,$w,9910);$globalResult=$readStructure();repairAssert($before!==$globalResult,'Global block hidden by legacy owner');
 $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('block',9921,$w,1,NOW())");$structure->apply(1,$w,9910);
 $pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='block' AND resource_id=9921 AND tenant_id=$w");$setupStructure('ordinary');$before=$readStructure();$structure->apply(1,$w,9910);repairAssert($readStructure()===$globalResult,'Legacy grant removal changed global block structure');
}finally{$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='block' AND resource_id=9921");}
// Rights disappearing during the write roll back earlier numbering and parent repair too.
$setupStructure('ordinary');$before=$readStructure();
$pdo->exec("CREATE TRIGGER structure_revoke AFTER UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99206 THEN UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'; END IF; END");
try{$fails(fn()=>$structure->apply(1,$w,9910));}finally{$pdo->exec('DROP TRIGGER structure_revoke');}
repairAssert($before===$readStructure(),'Mid-write permission revocation left structure changes');
repairAssert((int)$pdo->query("SELECT is_allowed FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'")->fetchColumn()===1,'Failed structure transaction did not roll back injected revocation');
$pdo->beginTransaction();try{try{$structure->apply(1,$w,9910);throw new RuntimeException('Caller transaction accepted');}catch(LogicException){}}finally{$pdo->rollBack();}
$_ENV['APP_ENV']='production';$fails(fn()=>$structure->apply(1,$w,9910));$_ENV['APP_ENV']='local';$pdo->exec('SET timestamp=DEFAULT');
echo "Automatic structure: $structureComparisons native reference cases; read-only/foreign/account/Sysadmin/role/lock/grant boundaries and complete parent/number/order rollback passed.\n";
