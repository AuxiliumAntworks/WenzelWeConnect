<?php
require __DIR__.'/CustomerPriceListShowRelationsReference.php';
require __DIR__.'/CooperationShowRelationsReference.php';
$pdo->exec('CREATE TABLE customer_price_lists(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,source_offer_id INT UNSIGNED,version_no INT UNSIGNED,name VARCHAR(255),status VARCHAR(20),created_at DATETIME,activated_at DATETIME)');
$pdo->exec('CREATE TABLE customer_price_list_items(id BIGINT UNSIGNED PRIMARY KEY,price_list_id BIGINT UNSIGNED,unit_price DECIMAL(14,2))');
// Multiple historic rows exercise the existing tie breaker; the current write path remains unique.
$pdo->exec('CREATE TABLE cooperation_agreements(id BIGINT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED,agreement_number VARCHAR(60),created_at DATETIME)');
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.cooperation.open',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$relations=new App\Tenancy\TenantOfferShowRelations($pdo);
$relationState=static function()use($pdo):string{$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);$out=['tables'=>$tables];foreach(['offers','customer_price_lists','unavailable_price_lists','customer_price_list_items','cooperation_agreements']as$t)if(in_array($t,$tables,true))$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return serialize($out);};
$readRelations=static function(int $actor=1,?int $tenant=null,int $offer=9940)use($pdo,$w,$relations,$relationState):array{
 $before=$relationState();$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 OfferOverviewTestPdo::$forbidWrites=true;OfferOverviewTestPdo::$writeAttempts=0;
 $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
 try{return $relations->data($actor,$tenant??$w,$offer);}
 finally{
  $GLOBALS['validation_forbid_global_pdo']=false;OfferOverviewTestPdo::$forbidWrites=false;
  repairAssert($pdo->inTransaction(),'Relations committed transaction');$pdo->rollBack();
  repairAssert(OfferOverviewTestPdo::$writeAttempts===0&&$GLOBALS['validation_global_pdo_calls']===0,'Relations attempted writes or global PDO');
  repairAssert($relationState()===$before,'Relations changed saved data');
 }
};
$setupRelations=static function(string $case)use($pdo):void{
 $pdo->exec('DELETE FROM customer_price_list_items');$pdo->exec('DELETE FROM customer_price_lists');$pdo->exec('DELETE FROM cooperation_agreements');
 if(in_array($case,['lists','both'],true)){
  $pdo->exec("INSERT INTO customer_price_lists VALUES(13000,1,9940,1,'V1','archived','2026-10-01 10:00:00','2026-10-01 11:00:00'),(13001,1,9940,2,'V2','active','2026-10-02 10:00:00','2026-10-02 11:00:00'),(13002,1,9940,3,'V3','draft','2026-10-03 10:00:00',NULL)");
  $pdo->exec('INSERT INTO customer_price_list_items VALUES(13000,13001,123.45)');
 }
 if(in_array($case,['cooperation','both'],true))$pdo->exec("INSERT INTO cooperation_agreements VALUES(13000,9940,'KV-OLD','2026-10-01 10:00:00'),(13001,9940,'KV-TIE1','2026-10-02 10:00:00'),(13002,9940,'KV-TIE2','2026-10-02 10:00:00')");
 // Same shared customer, other tenant/offer: neither list nor cooperation may leak.
 $pdo->exec("INSERT INTO customer_price_lists VALUES(13003,1,9943,99,'FOREIGN LIST','active','2026-10-04 10:00:00',NULL),(13004,1,9941,98,'OTHER OFFER','active','2026-10-04 10:00:00',NULL)");
 $pdo->exec("INSERT INTO cooperation_agreements VALUES(13003,9943,'FOREIGN-KV','2026-10-04 10:00:00'),(13004,9941,'OTHER-KV','2026-10-04 10:00:00')");
};
$relationCases=0;
foreach(['empty','lists','cooperation','both']as$case){
 $setupRelations($case);$expectedLists=App\Services\CustomerPriceListShowRelationsReference::usageForOffer($pdo,9940);
 $expectedCooperation=App\Services\CooperationShowRelationsReference::forOffer($pdo,9940)[0]??[];
 $expected=['customerPriceListUsage'=>$expectedLists,'relationErrors'=>[],'canViewOfferCooperation'=>true,'cooperationAgreementRow'=>$expectedCooperation,'cooperationAgreementId'=>(int)($expectedCooperation['id']??0),'cooperationAgreementNumber'=>(string)($expectedCooperation['agreement_number']??'')];
 repairAssert($readRelations()===$expected,'Relation server reference differs: '.$case);
 $page=$overview->data(1,$w,9940);repairAssert(array_intersect_key($page,$expected)===$expected,'Overview relation integration differs');$relationCases++;
}
repairAssert(array_column($expectedLists,'id')===[13002,13001,13000]&&$expectedCooperation['agreement_number']==='KV-TIE2','Version/status/order projection not exercised');
// A corrupt customer relation must not disclose even partial price-list names or versions.
$pdo->exec("INSERT INTO customer_price_lists VALUES(13005,2,9940,100,'WRONG CUSTOMER SECRET','active',NOW(),NULL)");
$broken=$readRelations();repairAssert($broken['customerPriceListUsage']===[]&&count($broken['relationErrors'])===1&&$broken['cooperationAgreementNumber']==='KV-TIE2','Corrupt customer relation leaked or lost independent cooperation');
$pdo->exec('DELETE FROM customer_price_lists WHERE id=13005');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.cooperation.open'");
$denied=$readRelations();repairAssert(!$denied['canViewOfferCooperation']&&$denied['cooperationAgreementRow']===[]&&$denied['cooperationAgreementId']===0&&$denied['cooperationAgreementNumber']===''&&$denied['customerPriceListUsage']===$expectedLists,'Cooperation denial leaks reference or removes independent list usage');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.cooperation.open'");
foreach([9943,9944]as$id)$fails(fn()=>$readRelations(1,$w,$id));$fails(fn()=>$readRelations(1,$g,9940));
try{$relations->data(1,$w,9940);throw new RuntimeException('No snapshot accepted');}catch(LogicException){}
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readRelations());}finally{$_ENV['TENANT_OFFER_READS']='1';}
// New versions/numbers and concurrent permission revocation cannot mix in one page read.
$before=$readRelations();OfferOverviewTestPdo::$beforeHeader=static function()use($other,$w):void{
 $other->beginTransaction();try{
  $other->exec("UPDATE customer_price_lists SET status='archived',name='Changed list' WHERE id=13001");
  $other->exec("UPDATE cooperation_agreements SET agreement_number='CHANGED-KV' WHERE id=13002");
  $other->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.cooperation.open'");
  $other->commit();
 }catch(Throwable $e){$other->rollBack();throw $e;}
};
$during=$overview->data(1,$w,9940);repairAssert(array_intersect_key($during,$before)===$before,'Mixed relation/rights generations');
$after=$readRelations();repairAssert($after['cooperationAgreementRow']===[]&&$after['customerPriceListUsage'][1]['status']==='archived','Next relation snapshot stale');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert($readRelations()['cooperationAgreementNumber']==='CHANGED-KV','Sysadmin denied by membership or individual restriction');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readRelations());
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readRelations());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
// Read failures are isolated and never fabricate list usage or agreement identifiers.
$pdo->exec('RENAME TABLE customer_price_lists TO unavailable_price_lists');
try{$missing=$readRelations();repairAssert($missing['customerPriceListUsage']===[]&&count($missing['relationErrors'])===1,'Failed list read appeared successful');}
finally{$pdo->exec('RENAME TABLE unavailable_price_lists TO customer_price_lists');}
echo "Offer relations: $relationCases exact server price-list/cooperation references; shared customer with foreign tenant/source offer, corrupt customer, stored price preservation, separate cooperation rights, overview concurrency, no writes/global PDO and account/feature/Sysadmin boundaries passed.\n";
