<?php
// Native writer integration, using the existing frozen operational references.
foreach(['offer_block_categories','offer_block_groups','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments']as$table){
    $pdo->exec('CREATE TABLE IF NOT EXISTS '.$table.'(id INT PRIMARY KEY)');
}
$addColumns('offer_block_instances',['required_hint'=>'TEXT']);
repairAssert(App\Services\OfferBlockReadinessService::blocks($pdo)&&App\Services\OfferBlockReadinessService::editor($pdo),'Maintenance fixture not ready');
$pdo->exec('UPDATE offer_text_templates SET is_active=0 WHERE id=9912');
$pdo->exec('SET timestamp=1791378000');
$maintenance=new App\Tenancy\TenantOfferShowMaintenance($pdo);
$empty=['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>'','errors'=>[]];
$run=static function(int $actor=1,?int $tenant=null,int $offer=9910)use($maintenance,$w):array{
    $GLOBALS['maintenance_forbid_global_pdo']=true;
    try{return $maintenance->run($actor,$tenant??$w,$offer);}
    finally{$GLOBALS['maintenance_forbid_global_pdo']=false;}
};
$maintenanceCases=0;
foreach([[false,[],false],[true,[],false],[true,[],true],[false,['auto_intro_template_profile'=>'standard','auto_intro_template_manually_edited'=>true],false],[true,['auto_daily_price_intro_template_applied'=>true],false],[true,['auto_intro_template_profile'=>'standard'],false],[false,['auto_intro_template_profile'=>'daily_price'],false]]as[$daily,$data,$mixed]){
    $setupIntro($daily,$data,$mixed);
    App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);
    $title=App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo,9910)?'Einleitung * Tagespreis':'Einleitung * Standard';
    $count=App\Services\OfferAutomaticIntroReference::applyAutomaticIntro($pdo,9910,1);$expected=$readIntro();
    $setupIntro($daily,$data,$mixed);$catalog=$introCatalogState();
    $actual=$run();repairAssert($actual===['automaticIntroTemplateApplied'=>$count,'automaticIntroTemplateTitle'=>$title,'errors'=>[]],'Combined maintenance result differs');
    repairAssert($expected===$readIntro()&&$catalog===$introCatalogState(),'Combined maintenance data/order or catalog differs');
    $before=$readIntro();$again=$run();repairAssert($again['automaticIntroTemplateApplied']===0&&$before===$readIntro(),'Repeat overwrote retained text/metadata');$maintenanceCases++;
}
// Fresh server behavior since the original 07.10 references: explicit service
// groups retain their stored order and offer-wide introduction, including history.
$addColumns('offer_block_instances',['service_group_kind'=>'VARCHAR(40) NULL','service_group_id'=>'INT NULL','service_group_order'=>'INT DEFAULT 0']);
$groupCases=0;
foreach(['parent','assigned-child','disabled-parent','empty-kind','foreign-offer','no-groups']as$case){
    $setup=static function()use($pdo,$setupIntro,$case):void{
        $setupIntro(true);$pdo->exec('UPDATE offer_block_instances SET service_group_kind=NULL,service_group_id=NULL,service_group_order=0');
        if($case==='parent')$pdo->exec("UPDATE offer_block_instances SET service_group_kind='spot',service_group_order=123 WHERE id=99100");
        if($case==='assigned-child')$pdo->exec('UPDATE offer_block_instances SET service_group_id=99100,service_group_order=321 WHERE id=99101');
        if($case==='disabled-parent')$pdo->exec("UPDATE offer_block_instances SET service_group_kind='spot',is_enabled=0 WHERE id=99100");
        if($case==='empty-kind')$pdo->exec("UPDATE offer_block_instances SET service_group_kind='' WHERE id=99100");
        if($case==='foreign-offer')$pdo->exec("UPDATE offer_block_instances SET service_group_kind='spot' WHERE offer_id=9911");
    };
    $setup();$before=$readIntro();
    App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);
    $count=App\Services\OfferAutomaticIntroReference::applyAutomaticIntro($pdo,9910,1);$expected=$readIntro();
    $setup();$actual=$run();repairAssert($actual['errors']===[]&&$actual['automaticIntroTemplateApplied']===$count&&$expected===$readIntro(),'Service-group maintenance diverged: '.$case);
    if(in_array($case,['parent','assigned-child'],true))repairAssert($before===$readIntro(),'Stored group content/order changed');
    $groupCases++;
}
$setupIntro(false);$pdo->exec('UPDATE offer_block_instances SET service_group_kind=NULL,service_group_id=NULL,service_group_order=0');
// Reader, locked offer and missing block schema: no automatic write.
$setupIntro(false);$before=$readIntro();
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
repairAssert($run()===$empty&&$before===$readIntro(),'Read-only offer did not skip maintenance');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
foreach(['sent','accepted','archived']as$status){$setupIntro(false);$pdo->prepare('UPDATE offers SET status=? WHERE id=9910')->execute([$status]);$before=$readIntro();repairAssert($run()===$empty&&$before===$readIntro(),'Locked offer was changed');}
$setupIntro(false);$before=$readIntro();$pdo->exec('RENAME TABLE offer_surcharge_types TO maintenance_unavailable_surcharges');
try{repairAssert($run()===$empty&&$before===$readIntro(),'Missing blocks ran maintenance');}finally{$pdo->exec('RENAME TABLE maintenance_unavailable_surcharges TO offer_surcharge_types');}
// No editor schema skips structure, while the existing independent intro still runs.
$setupIntro(false);$count=App\Services\OfferAutomaticIntroReference::applyAutomaticIntro($pdo,9910,1);$expected=$readIntro();
$setupIntro(false);$pdo->exec('ALTER TABLE offer_block_instances RENAME COLUMN required_hint TO maintenance_hidden_hint');
try{$actual=$run();}finally{$pdo->exec('ALTER TABLE offer_block_instances RENAME COLUMN maintenance_hidden_hint TO required_hint');}
repairAssert($actual['automaticIntroTemplateApplied']===$count&&$actual['errors']===[]&&$expected===$readIntro(),'Missing editor suppressed intro or persisted structure');
// A failed structure step rolls back its own partial changes, then intro continues.
$setupStructure('ordinary');App\Services\OfferAutomaticIntroReference::applyAutomaticIntro($pdo,9910,1);$expected=$readStructure();$setupStructure('ordinary');
$pdo->exec("CREATE TRIGGER maintenance_structure_fail BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99206 AND NEW.sort_order<>OLD.sort_order THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic structure failure'; END IF; END");
try{$actual=$run();}finally{$pdo->exec('DROP TRIGGER maintenance_structure_fail');}
repairAssert(count($actual['errors'])===1&&str_starts_with($actual['errors'][0],'Automatische Bausteinstruktur: ')&&$actual['automaticIntroTemplateApplied']===1&&$readStructure()===$expected,'Structure failure suppressed intro or left partial structure');
// A failed intro step retains the earlier successfully committed structure.
$setupStructure('ordinary');App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);$expected=$readStructure();$setupStructure('ordinary');
$pdo->exec("CREATE TRIGGER maintenance_intro_fail BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99200 AND NEW.content<>OLD.content THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic intro failure'; END IF; END");
try{$actual=$run();}finally{$pdo->exec('DROP TRIGGER maintenance_intro_fail');}
repairAssert(count($actual['errors'])===1&&str_starts_with($actual['errors'][0],'Automatische Einleitung: ')&&$actual['automaticIntroTemplateApplied']===0&&$readStructure()===$expected,'Intro failure reverted prior structure or left partial intro');
// Real second connection: authorization changes AFTER the preflight cannot authorize writes.
$otherMaintenance=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$setupIntro(false);$before=$readIntro();
ShowMaintenanceTestPdo::$afterCommit=static function()use($otherMaintenance,$w):void{
    ShowMaintenanceTestPdo::$afterCommit=null;
    $otherMaintenance->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
};
try{$actual=$run();}finally{ShowMaintenanceTestPdo::$afterCommit=null;}
repairAssert(count($actual['errors'])===2&&$actual['automaticIntroTemplateApplied']===0&&$before===$readIntro(),'Stale preflight permission wrote data');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
// A new business lock between the two independent steps suppresses intro without undoing structure.
$setupStructure('ordinary');App\Services\OfferAutomaticStructureReference::applyAuto($pdo,9910,false);$expected=$readStructure();$setupStructure('ordinary');$commits=0;
ShowMaintenanceTestPdo::$afterCommit=static function()use($otherMaintenance,&$commits):void{
    if(++$commits===2){ShowMaintenanceTestPdo::$afterCommit=null;$otherMaintenance->exec("UPDATE offers SET status='sent' WHERE id=9910");}
};
try{$actual=$run();}finally{ShowMaintenanceTestPdo::$afterCommit=null;}
repairAssert($actual===$empty&&$expected===$readStructure(),'New lock after structure did not suppress intro');
// Live global Sysadmin bypass, followed by account/role revocation; no membership/grant repair.
$setupIntro(false);$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
repairAssert($run()['automaticIntroTemplateApplied']===1,'Sysadmin blocked by membership/individual deny');
$setupIntro(false);$before=$readIntro();$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$run());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$run());repairAssert($before===$readIntro(),'Account/role revocation wrote data');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
$fails(fn()=>$run(1,$g,9910));$fails(fn()=>$run(1,$w,9911));
$pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=9910");$fails(fn()=>$run());$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=9910');
$_ENV['APP_ENV']='production';$fails(fn()=>$run());$_ENV['APP_ENV']='local';
$pdo->beginTransaction();try{try{$run();throw new RuntimeException('Accepted caller transaction');}catch(LogicException){repairAssert($pdo->inTransaction(),'Ended caller transaction');}}finally{$pdo->rollBack();}
$pdo->exec('SET timestamp=DEFAULT');
echo "Offer show maintenance: $maintenanceCases exact combined server comparisons and $groupCases current service-group references; read-only/locked/readiness skips, independent rollback/continuation, live two-connection revocation/lock, Sysadmin/account/tenant boundaries, no global PDO or catalog writes passed.\n";
