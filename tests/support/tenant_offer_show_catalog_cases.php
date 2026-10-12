<?php
require __DIR__.'/OfferValidationCatalogReference.php';
$addOverviewColumns('offer_blocks',['description'=>'TEXT','category_id'=>'INT','default_title'=>'VARCHAR(150)','is_repeatable'=>'INT DEFAULT 0']);
$addOverviewColumns('offer_block_categories',['name'=>'VARCHAR(150)']);
$addOverviewColumns('offer_block_groups',['code'=>'VARCHAR(80)','name'=>'VARCHAR(150)']);
$pdo->exec("INSERT INTO offer_block_categories(id,name) VALUES(9990,'Kategorie')");
$pdo->exec("INSERT INTO offer_block_groups(id,code,name) VALUES(9990,'general','Allgemein'),(9991,'terms','Bedingungen'),(9992,'contact','Kontakt'),(9993,'corporate_contact','Firmenkontakt')");
$pdo->exec("INSERT INTO offer_blocks(id,name,code,description,block_type,group_code,category_id,default_title,default_display_number,sort_order,is_active) VALUES
 (99900,'Bedingungen','custom.terms','Beschreibung','text','terms',9990,'Thema T','99',30,1),
 (99901,'Allgemeiner Text','custom.general','Mehrzeilig','text','general',9990,'Thema G','',10,1),
 (99902,'Ausgeschlossen','custom.text.kontaktdaten','','text','contact',9990,'','',1,1),
 (99903,'Firmenkontakt','custom.corporate','','text','corporate_contact',9990,'','',1,1),
 (99904,'Inaktiv','custom.inactive','','text','general',9990,'','',0,0),
 (99905,'Fremde Vorlage','custom.foreign','','text','general',9990,'GEHEIM','',0,0)");
foreach([99900,99901,99902,99903,99904]as$id)$pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',$id,$w)");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',99905,$g)");
$catalog=new App\Tenancy\TenantOfferBlockCatalog($pdo);
$catalogState=static function()use($pdo):string{$out=[];foreach(['offer_blocks','offer_block_instances','offer_structure_rules','tenant_offer_resources','tenant_offer_resource_grants']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll();return serialize($out);};
$readCatalog=static function()use($overview,$w,$catalogState):array{$before=$catalogState();$page=$overview->data(1,$w,9940);repairAssert($before===$catalogState(),'Catalog read wrote rule/catalog/content data');repairAssert($page['catalogErrors']===[],'Catalog failed: '.json_encode($page['catalogErrors']));return $page['availableBlocks'];};
$compareCatalog=static function(string $case)use($pdo,$readCatalog):void{
 App\Services\OfferStructureService::rules(true);
 $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{$expected=(new App\Services\OfferShowDataServiceOverviewReference())->sections($pdo,9940)['availableBlocks'];}finally{if($pdo->inTransaction())$pdo->rollBack();}
 repairAssert($readCatalog()===$expected,'Catalog projection differs: '.$case);
};
$compareCatalog('without sector schema');$catalogCases=1;
$addOverviewColumns('offer_blocks',['sector_code'=>'VARCHAR(80)']);
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_sectors(code VARCHAR(80) PRIMARY KEY,name VARCHAR(160),sort_order INT,is_active INT)');
$pdo->exec("INSERT INTO offer_block_sectors(code,name,sort_order,is_active) VALUES('general','Allgemein',10,1),('road','Straße',20,1),('warehouse','Lager',30,1)");
$pdo->exec("UPDATE offer_blocks SET sector_code='road' WHERE id=99900");$pdo->exec("UPDATE offer_blocks SET sector_code='general' WHERE id=99901");
$compareCatalog('legacy sector column');$catalogCases++;
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_sector_map(block_id INT,sector_code VARCHAR(80),sort_order INT)');
$pdo->exec("INSERT INTO offer_block_sector_map VALUES(99900,'warehouse',10),(99900,'road',20),(99901,'unknown',10)");
$compareCatalog('multiple and unknown sectors');$catalogCases++;
$pdo->exec("UPDATE offer_block_sectors SET is_active=0 WHERE code='warehouse'");$compareCatalog('inactive sector label');$catalogCases++;
$pdo->exec("UPDATE offer_structure_rules SET is_active=0 WHERE area_key='terms'");$compareCatalog('inactive owned rule fallback');$catalogCases++;
$pdo->exec("UPDATE offer_structure_rules SET is_active=1,sort_order=1 WHERE area_key='terms'");$compareCatalog('custom structure order');$catalogCases++;
$expected=$readCatalog();repairAssert(count($expected)===2,'Library exclusions changed');
$pdo->exec('UPDATE offer_blocks SET is_active=1 WHERE id=99905');$expected=$readCatalog();repairAssert(in_array(99905,array_column($expected,'id'),true),'Global library row hidden by legacy owner');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('block',99905,$w,1,NOW())");repairAssert(in_array(99905,array_column($readCatalog(),'id'),true),'Shared library row missing');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='block' AND resource_id=99905 AND tenant_id=$w");repairAssert($readCatalog()===$expected,'Legacy grant removal changed global library');
// Legacy ownership must not remove any global candidate before the existing 50-row cap.
$insert=$pdo->prepare('INSERT INTO offer_blocks(id,name,code,block_type,group_code,default_title,sort_order,is_active) VALUES(?,?,?,"text",?,?,?,1)');
for($i=0;$i<106;$i++){$id=100000+$i;$insert->execute([$id,'Kandidat '.$i,'candidate.'.$i,'candidate_group','Titel '.$i,$i]);$owner=$i<51?$g:$w;$pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',$id,$owner)");}
$readCandidates=static function(string $group,int $actor=1)use($pdo,$catalog,$w):array{$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();try{return $catalog->candidates($actor,$w,9940,$group);}finally{$pdo->rollBack();}};
$candidates=$readCandidates('candidate_group');repairAssert(array_column($candidates,'id')===range(100000,100049),'Global candidates incorrectly filtered before cap');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='block' AND resource_id BETWEEN 100000 AND 100105");
$reference=App\Services\OfferValidationCatalogReference::groupCandidateBlocks($pdo,'candidate_group');repairAssert($readCandidates('candidate_group')===$reference,'All-owned candidate order/limit changed');
repairAssert(App\Services\OfferValidationService::groupCandidateBlocks($pdo,'candidate_group')===$reference,'Existing unfiltered caller changed');
$insert->execute([100200,'Bevorzugt','wenzel.contact_placeholder','contact','',1]);$insert->execute([100201,'Alternative','custom.contact','contact','',2]);
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',100200,$w),('block',100201,$w)");
repairAssert($readCandidates('contact')===App\Services\OfferValidationCatalogReference::groupCandidateBlocks($pdo,'contact'),'Preferred placeholder changed');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='block' AND resource_id=100200");
repairAssert(array_column($readCandidates('contact'),'id')===[100200],'Global preferred placeholder hidden by legacy owner');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('block',100200,$w,1,NOW())");repairAssert(array_column($readCandidates('contact'),'id')===[100200],'Explicit preferred grant ignored');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='block' AND resource_id=100200 AND tenant_id=$w");repairAssert(array_column($readCandidates('contact'),'id')===[100200],'Legacy grant removal hid global preferred placeholder');
repairAssert($readCandidates('   ')===[]&&$readCandidates('missing-group')===[],'Empty/unknown group changed');
$old=$readCatalog();OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->beginTransaction();try{$other->exec("UPDATE offer_blocks SET name='NEUER NAME' WHERE id=99900");$other->exec("UPDATE offer_block_sectors SET name='NEUE SPARTE' WHERE code='road'");$other->commit();}catch(Throwable $e){$other->rollBack();throw $e;}};
repairAssert($overview->data(1,$w,9940)['availableBlocks']===$old,'Mixed catalog/sector snapshot');$fresh=$readCatalog();$byId=array_column($fresh,null,'id');repairAssert($byId[99900]['name']==='NEUER NAME'&&str_contains($byId[99900]['picker_sector_label'],'NEUE SPARTE'),'Next catalog snapshot missed changes');
try{$catalog->available(1,$w,9940);throw new RuntimeException('Missing snapshot accepted');}catch(LogicException){}
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert($readCatalog()===$fresh,'Sysadmin catalog blocked');$readCandidates('contact');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readCandidates('contact'));$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readCandidates('contact'));}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");}
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readCandidates('contact'));}finally{$_ENV['TENANT_OFFER_READS']='1';}
echo "Offer catalog: $catalogCases exact native picker projections; global candidate cap/preference independent of legacy grants, existing caller parity, no writes, consistent snapshot and account/feature boundaries passed.\n";
