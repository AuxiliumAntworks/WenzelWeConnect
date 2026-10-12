<?php
require __DIR__.'/OfferDetailSupplementOverviewReference.php';
require __DIR__.'/OfferPdfArchiveOverviewReference.php';
require __DIR__.'/OfferPublicDownloadOverviewReference.php';
$keys=['offerDocumentCount','offerPdfArchiveCount','offerPublicPdfAccessCount','tpls'];
$setSupplementRight=static function(string $action,int $allow)use($pdo,$w):void{$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.$action',$allow) ON DUPLICATE KEY UPDATE is_allowed=$allow");};
foreach(['documents.view','archives.view','download_log.view']as$a)$setSupplementRight($a,1);
$readSupplement=static fn()=>array_intersect_key($overview->data(1,$w,9940),array_flip($keys));
$referenceSupplement=static function()use($pdo):array{
 $_ENV['TENANT_OFFER_READS']='0';
 try{$data=App\Services\OfferDetailSupplementOverviewReference::data($pdo,['id'=>9940]);$data['offerPdfArchiveCount']=App\Services\OfferPdfArchiveOverviewReference::count($pdo,9940);$data['offerPublicPdfAccessCount']=App\Services\OfferPublicDownloadOverviewReference::count($pdo,9940);return $data;}finally{$_ENV['TENANT_OFFER_READS']='1';}
};
$compareSupplement=static function(string $case)use($readSupplement,$referenceSupplement):void{repairAssert($readSupplement()===$referenceSupplement(),'Supplement reference mismatch: '.$case);};
$compareSupplement('unprepared optional schema');$supplementCases=1;
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_documents(id INT PRIMARY KEY,offer_id INT,document_type VARCHAR(30),archive_event VARCHAR(30),is_immutable INT,created_at DATETIME)');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_public_pdf_access_log(id INT PRIMARY KEY,offer_id INT,created_at DATETIME)');
$addOverviewColumns('offer_documents',['archive_event'=>'VARCHAR(30)','is_immutable'=>'INT']);
$addOverviewColumns('offer_block_template_sets',['name'=>'VARCHAR(100)','is_active'=>'INT DEFAULT 0','sort_order'=>'INT DEFAULT 0']);
$pdo->exec('CREATE TABLE offer_block_template_items(id INT PRIMARY KEY,template_id INT,block_id INT)');
$compareSupplement('empty');$supplementCases++;
$pdo->exec("INSERT INTO offer_block_template_sets(id,name,is_active,sort_order) VALUES(9960,'Zweite Vorlage',1,20),(9961,'Erste Vorlage',1,10),(9962,'Inaktiv',0,0),(9963,'Fremd',0,1),(9964,'Ohne Zuordnung',0,0)");
$pdo->exec("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('block_template',9960,$w),('block_template',9961,$w),('block_template',9962,$w),('block_template',9963,$g)");
$pdo->exec('INSERT INTO offer_block_template_items VALUES(9960,9960,1),(9961,9960,2),(9962,9962,1),(9963,9963,1)');
$pdo->exec("INSERT INTO offer_documents(id,offer_id,document_type,archive_event,is_immutable,created_at) VALUES(9960,9940,'pdf','sent',1,NOW()),(9961,9940,'pdf',NULL,0,NOW()),(9962,9940,'xlsx','sent',1,NOW()),(9963,9940,'pdf','historic',0,NOW()),(9964,9943,'pdf','sent',1,NOW())");
$pdo->exec('INSERT INTO offer_public_pdf_access_log VALUES(9960,9940,NOW()),(9961,9940,NOW()),(9962,9943,NOW())');
$compareSupplement('mixed documents including non-immutable historical archive');$supplementCases++;
$expected=$readSupplement();repairAssert($expected['offerDocumentCount']===4&&$expected['offerPdfArchiveCount']===2&&$expected['offerPublicPdfAccessCount']===2,'Existing counters changed');
repairAssert(array_column($expected['tpls'],'id')===[9961,9960]&&array_column($expected['tpls'],'item_count')===[0,2],'Existing template sorting/count changed');
$pdo->exec('UPDATE offer_block_template_sets SET is_active=1 WHERE id IN (9963,9964)');
$expected=$readSupplement();repairAssert(array_column($expected['tpls'],'id')===[9964,9963,9961,9960],'Global unregistered/other-owner template hidden');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('block_template',9963,$w,1,NOW())");
repairAssert(array_column($readSupplement()['tpls'],'id')===[9964,9963,9961,9960],'Legacy grant changed global template selection');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='block_template' AND resource_id=9963 AND tenant_id=$w");
repairAssert($readSupplement()===$expected,'Legacy grant removal changed global templates');
foreach(['documents.view'=>'offerDocumentCount','archives.view'=>'offerPdfArchiveCount','download_log.view'=>'offerPublicPdfAccessCount']as$action=>$key){
 $setSupplementRight($action,0);$actual=$readSupplement();$denied=$expected;$denied[$key]=0;repairAssert($actual===$denied,'Separate action denied incorrectly: '.$action);$setSupplementRight($action,1);
}
$state=static function()use($pdo):string{$data=[];foreach(['offer_documents','offer_public_pdf_access_log','offer_block_template_sets','offer_block_template_items','tenant_offer_resources','tenant_offer_resource_grants']as$t)$data[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll();return serialize($data);};
$before=$state();$readSupplement();repairAssert($before===$state(),'Supplement read changed stored data');
// Concurrent document arrival and template deactivation must appear together in the next read.
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('block_template',9963,$w,1,NOW())");$old=$readSupplement();
OfferOverviewTestPdo::$beforeHeader=static function()use($other,$w):void{$other->beginTransaction();try{$other->exec("INSERT INTO offer_documents(id,offer_id,document_type,archive_event,is_immutable,created_at) VALUES(9965,9940,'pdf','sent',1,NOW())");$other->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='block_template' AND resource_id=9963 AND tenant_id=$w");$other->exec('UPDATE offer_block_template_sets SET is_active=0 WHERE id IN (9963,9964)');$other->commit();}catch(Throwable $e){$other->rollBack();throw $e;}};
repairAssert($readSupplement()===$old,'Mixed counter/grant snapshot');$fresh=$readSupplement();repairAssert($fresh['offerDocumentCount']===5&&$fresh['offerPdfArchiveCount']===3&&array_column($fresh['tpls'],'id')===[9961,9960],'Next snapshot missed committed changes');
foreach(['documents.view','archives.view','download_log.view']as$a)$setSupplementRight($a,0);
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert($readSupplement()===$fresh,'Sysadmin without membership/with explicit denies blocked');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readSupplement());$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readSupplement());}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");foreach(['documents.view','archives.view','download_log.view']as$a)$setSupplementRight($a,1);}
$pdo->exec('UPDATE offer_block_template_sets SET is_active=0 WHERE id IN (9963,9964)');
$pdo->exec('ALTER TABLE offer_documents DROP COLUMN archive_event');$compareSupplement('missing historical archive column');$supplementCases++;
$pdo->exec('DROP TABLE offer_block_template_items');$compareSupplement('missing template child table');$supplementCases++;
echo "Offer supplement: $supplementCases native existing counter/template comparisons; separate read rights, global templates without registration/grants and inactive exclusion, concurrent snapshot, read-only state and Sysadmin boundaries passed.\n";
