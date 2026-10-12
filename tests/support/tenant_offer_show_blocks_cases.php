<?php
require __DIR__.'/OfferBlockOrderingOverviewReference.php';
require __DIR__.'/OfferStructureOverviewReference.php';
$addOverviewColumns('offer_blocks',['name'=>'VARCHAR(150)','code'=>'VARCHAR(100)','block_type'=>'VARCHAR(80)','config_json'=>'TEXT','group_code'=>'VARCHAR(100)','structure_area_key'=>'VARCHAR(80)','default_display_number'=>'VARCHAR(40)','default_data_json'=>'LONGTEXT','default_content'=>'LONGTEXT','is_required'=>'INT','sort_order'=>'INT','is_active'=>'INT DEFAULT 1']);
$addOverviewColumns('offer_block_instances',['block_id'=>'INT','block_code'=>'VARCHAR(100)','content'=>'LONGTEXT','edit_status'=>'VARCHAR(20)','group_code'=>'VARCHAR(100)','structure_manual_order'=>'INT','structure_area'=>'VARCHAR(80)','structure_parent_id'=>'INT','display_number'=>'VARCHAR(40)','required_hint'=>'VARCHAR(150)']);
$addOverviewColumns('offer_structure_rules',['created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('ALTER TABLE offer_structure_rules MODIFY id INT AUTO_INCREMENT, ADD UNIQUE KEY block_rule_area(area_key)');
foreach(['offer_block_categories','offer_surcharge_types','offer_block_groups','offer_locations']as$t)$pdo->exec('CREATE TABLE IF NOT EXISTS '.$t.'(id INT PRIMARY KEY)');
App\Services\OfferStructureService::rules(true);
$pdo->exec("INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'structure_rule',id,$w FROM offer_structure_rules WHERE area_key<>'foreign_only'");
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='structure_rule' AND resource_id<>9999");
$defs=[9980=>['logistics.services','logistics_group','logistics_container'],9981=>['warehouse.logistics','warehouse_logistics','warehouse_logistics'],9982=>['surcharge.additional_services','additional_services','road_additional'],9983=>['custom.terms','text','terms'],9984=>['wenzel.contact_group','contact_group','contact_container'],9985=>['wenzel.contact_persons_placeholder','contact_placeholder','contact_persons'],9986=>['intro.signature','intro_text','front'],9987=>['custom.general','text','general']];
foreach($defs as$id=>[$code,$kind,$area]){
 $pdo->prepare('INSERT INTO offer_blocks(id,name,code,block_type,config_json,structure_area_key,default_data_json,default_content,sort_order) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$area,$code,$kind,json_encode(['editor'=>$kind]),$area,'{}','LIBRARY CONTENT',10]);
 $pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',$id,$w)");
}
$setupBlocks=static function(string $case)use($pdo):void{
 $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=9940');
 $rows=[[99800,9986,0,null,'{}'],[99801,9980,20,null,'{}'],[99802,9981,30,99801,'{}'],[99803,9980,50,null,'{}'],[99804,9981,60,99803,'{}'],[99805,9982,70,99803,'{}'],[99806,9983,90,null,'{}'],[99807,9984,100,null,'{"contact_child_ids":[99808]}'],[99808,9985,110,null,'{}'],[99809,9987,120,null,'{}']];
 if($case==='empty')$rows=[];
 if($case==='legacy-children'){$rows[2][3]=null;$rows[4][3]=null;$rows[5][3]=null;$rows[1][4]='{"logistics_child_ids":[99805]}';$rows[3][4]='{"logistics_child_ids":[99805,99804]}';}
 if($case==='foreign-parent')$rows[2][3]=9971;
 if($case==='manual-ranks'){$rows[1][2]=200;$rows[3][2]=15;}
 if($case==='missing-library')$rows[9][1]=999997;
 // Keep the positional insert explicit; reference output must retain every saved field.
 $s=$pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,title,content,data_json,sort_order,document_sort_order,structure_manual_order,structure_parent_id,structure_area,group_code,display_number,is_enabled,edit_status) VALUES(?,9940,?,"KEEP TITLE","KEEP CONTENT",?,?,?,?,?,"general",NULL,"OLD",1,"open")');
 foreach($rows as[$id,$block,$rank,$parent,$data])$s->execute([$id,$block,$data,$rank,$rank,$rank,$parent]);
 $pdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_id,title,content,data_json,display_number,is_enabled) VALUES(99810,9940,9981,'Disabled','KEEP DISABLED','{}','KEEP',0)");
};
$blockState=static function()use($pdo):string{$state=[];foreach(['offer_block_instances','offer_blocks','offer_structure_rules','tenant_offer_resources','tenant_offer_resource_grants']as$t)$state[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll();return serialize($state);};
$readBlocks=static function()use($overview,$w,$blockState):array{$before=$blockState();$page=$overview->data(1,$w,9940);repairAssert($before===$blockState(),'Block reader persisted numbering/rules/content');return $page;};
$compareBlocks=static function(string $case,bool $editor=true)use($pdo,$readBlocks,$w):void{
 // Native historical service in its old path, with catalog normalization confined to this synthetic fixture.
 App\Services\OfferStructureService::rules(true);
 $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{$expected=(new App\Services\OfferShowDataServiceOverviewReference())->sections($pdo,9940)['blockInstances'];}finally{if($pdo->inTransaction())$pdo->rollBack();}
 $page=$readBlocks();repairAssert($page['blocksReady']&&$page['blockEditorReady']===$editor&&$page['blockErrors']===[],'Block fixture not ready: '.json_encode($page['blockErrors']));repairAssert($page['blockInstances']===$expected,'Block reference mismatch: '.$case);
 // Independently frozen old ordering algorithm, plus full map comparison including labels.
 repairAssert(App\Services\OfferBlockOrderingOverviewReference::prepareInstances($expected)===$expected,'Frozen old ordering differs: '.$case);
 $pdo->beginTransaction();try{$rules=(new App\Tenancy\TenantOfferStructureRules($pdo))->capture($w);}finally{$pdo->rollBack();}
 $layout=new App\Services\OfferStructureLayout($rules);
 foreach(['logistics_container','contact_container']as$area)repairAssert(App\Services\OfferStructureOverviewReference::adminNumberMapForSuperblock($expected,$area)===App\Services\OfferStructureService::adminNumberMapForSuperblock($expected,$area,$layout),'Explicit map differs: '.$case);
};
$blockCases=0;
foreach(['empty','ordinary','legacy-children','foreign-parent','manual-ranks','missing-library']as$case){$setupBlocks($case);$compareBlocks($case);$blockCases++;}
$setupBlocks('ordinary');$pdo->exec('UPDATE offer_blocks SET is_active=0 WHERE id=9981');$compareBlocks('inactive library');$blockCases++;
$pdo->exec("UPDATE offer_structure_rules SET is_active=0 WHERE area_key='terms'");$compareBlocks('inactive owned default rule');$blockCases++;
$pdo->exec("UPDATE offer_structure_rules SET is_active=1 WHERE area_key='terms'");App\Services\OfferStructureService::rules(true);
$pdo->exec('ALTER TABLE offer_block_instances CHANGE required_hint hidden_required_hint VARCHAR(150)');$compareBlocks('legacy editor schema',false);$blockCases++;
$pdo->exec('ALTER TABLE offer_block_instances CHANGE hidden_required_hint required_hint VARCHAR(150)');
$expected=$readBlocks()['blockInstances'];
foreach([['block',9981],['structure_rule',(int)$pdo->query("SELECT id FROM offer_structure_rules WHERE area_key='terms'")->fetchColumn()]]as[$kind,$id]){
 $pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='$kind' AND resource_id=$id");$page=$readBlocks();repairAssert($page['blockInstances']===$expected&&$page['blockErrors']===[],'Global block/rule hidden by legacy owner');
 $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('$kind',$id,$w,1,NOW())");repairAssert($readBlocks()['blockInstances']===$expected,'Shared block/rule missing');
 $pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='$kind' AND resource_id=$id AND tenant_id=$w");repairAssert($readBlocks()['blockInstances']===$expected,'Legacy grant removal hid global block/rule');
 $pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='$kind' AND resource_id=$id");
}
$old=$readBlocks()['blockInstances'];OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->beginTransaction();try{$other->exec("UPDATE offer_block_instances SET content='NEW SAVED' WHERE id=99806");$other->exec("UPDATE offer_blocks SET name='NEW LIBRARY' WHERE id=9983");$other->commit();}catch(Throwable $e){$other->rollBack();throw $e;}};
repairAssert($overview->data(1,$w,9940)['blockInstances']===$old,'Mixed block/library snapshot');$fresh=$readBlocks()['blockInstances'];$indexed=array_column($fresh,null,'id');repairAssert($indexed[99806]['content']==='NEW SAVED'&&$indexed[99806]['library_name']==='NEW LIBRARY','Next block snapshot missing changes');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert($readBlocks()['blockInstances']===$fresh,'Sysadmin block read blocked');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readBlocks());$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readBlocks());}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");}
echo "Offer blocks: $blockCases native full block projections/maps, explicit library/rule grants and revocation, saved content/number preservation, consistent snapshot and account boundaries passed.\n";
