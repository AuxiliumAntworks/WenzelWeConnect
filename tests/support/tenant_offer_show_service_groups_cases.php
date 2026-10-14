<?php
require __DIR__.'/OfferServiceGroupShowReference.php';
// Existing additive migration, synthetic database only; display never installs its own schema.
$pdo->exec(file_get_contents(dirname(__DIR__,2).'/_database/migrations/398_offer_service_groups.sql'));
foreach(['offer_block_instances','offer_blocks','offer_block_template_sets'] as $table) {
    App\Core\DatabaseSchema::cachedColumns($pdo,$table,true);
}
$_ENV['OFFER_SERVICE_GROUPS']='1';
$reader=new App\Tenancy\TenantOfferShowServiceGroups($pdo);
$setGroupEdit=static function(int $value) use($pdo,$w):void {
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',$value) ON DUPLICATE KEY UPDATE is_allowed=$value");
};
$setGroupEdit(1);
// The focused binding runner skips unrelated state cases that normally define this reset.
$clearLock ??= static function()use($pdo):void{
    $columns=App\Core\DatabaseSchema::cachedColumns($pdo,'offers');
    $updates=["status='draft'"];
    foreach(['approval_status'=>"'not_requested'",'sent_at'=>'NULL','delivered_at'=>'NULL','downloaded_at'=>'NULL','customer_response_at'=>'NULL','sent_edit_unlocked_at'=>'NULL'] as $field=>$value)if(isset($columns[$field]))$updates[]=$field.'='.$value;
    $pdo->exec('UPDATE offers SET '.implode(',',$updates).' WHERE id=9940');
};
$clearLock();
$groupSavedState=static function() use($pdo):string {
    $state=['tables'=>$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)];
    foreach(['offers','offer_block_instances','offer_blocks','offer_block_template_sets','offer_service_group_events'] as $t) {
        $state[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    return serialize($state);
};
$readGroups=static function(int $actor=1,?int $tenant=null,int $offer=9940) use($pdo,$w,$reader,$groupSavedState):array {
    $before=$groupSavedState();
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
    OfferOverviewTestPdo::$forbidWrites=true;OfferOverviewTestPdo::$writeAttempts=0;
    $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
    try{return $reader->data($actor,$tenant??$w,$offer);}
    finally {
        OfferOverviewTestPdo::$forbidWrites=false;$GLOBALS['validation_forbid_global_pdo']=false;
        repairAssert($pdo->inTransaction(),'Group reader ended snapshot');$pdo->rollBack();
        repairAssert(OfferOverviewTestPdo::$writeAttempts===0&&$GLOBALS['validation_global_pdo_calls']===0,'Group reader used writes/global PDO');
        repairAssert($groupSavedState()===$before,'Group display changed persisted state');
    }
};
$groupComparisons=0;
$compareGroups=static function(string $case,bool $editable=true) use($pdo,$readGroups,$overview,$w,&$groupComparisons):array {
    $expected=App\Services\OfferServiceGroupShowReference::forOffer($pdo,9940,$editable);
    $actual=$readGroups();
    repairAssert($actual['serviceGroupUi']===$expected,'Current server group projection differs: '.$case);
    $rows=(new App\Services\OfferServiceGroupService($pdo))->rows(9940);
    repairAssert($actual['blockRemovalUi']===['revision'=>App\Services\OfferServiceGroupService::revision($rows),'instance_ids'=>array_map('intval',array_column($rows,'id'))],'Removal context differs from all own raw rows: '.$case);
    $page=$overview->data(1,$w,9940);
    repairAssert($page['serviceGroupUi']===$expected,'Group data missing from common snapshot: '.$case);
    repairAssert($page['blockRemovalUi']===$actual['blockRemovalUi'],'Removal link data missing from same overview snapshot');
    $bindingSession=[];
    $bindings=App\Views\TenantOfferShowBindings::fromOverview($page,['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],$bindingSession);
    repairAssert(strlen($bindingSession['tenant_permission_form_key'])===64,'Shared binding did not create a session key');
    repairAssert(($bindings['serviceGroupForms']!==null)===($editable && $page['serviceGroupUi']!==[]),'Group form binding ignored edit/feature state');
    foreach($page['blockRemovalUi']['instance_ids'] as $instanceId){
        $href=html_entity_decode(App\Views\OfferBlockRemovalLinks::href($bindings['blockRemovalLinks'],9940,$instanceId));
        parse_str((string)parse_url($href,PHP_URL_QUERY),$linkInput);
        $claims=App\Tenancy\TenantOfferBlockRemovalLink::verify($linkInput,$bindingSession['tenant_permission_form_key'],1);
        repairAssert($claims['expected']===$page['blockRemovalUi']['revision']&&$claims['block']===$instanceId&&$claims['tenant']===$w&&$claims['workspace']==='synthetic-workspace','Bound removal link drifted from authorized snapshot');
    }
    if($bindings['serviceGroupForms']!==null){
        $fields=App\Views\OfferServiceGroupForms::fields($bindings['serviceGroupForms'],9940,$page['serviceGroupUi']['revision']);
        preg_match('/name="tenant_context" value="([^"]+)"/',$fields,$m);preg_match('/name="tenant_signature" value="([^"]+)"/',$fields,$n);
        repairAssert(isset($m[1],$n[1]),'Signed group fields missing');
        $formClaims=App\Tenancy\TenantOfferServiceGroupFormContext::verify(['tenant_context'=>$m[1],'tenant_signature'=>$n[1],'offer_id'=>'9940','revision'=>$page['serviceGroupUi']['revision'],'action'=>'create'],$bindingSession['tenant_permission_form_key'],1);
        repairAssert($formClaims['expected']===$page['blockRemovalUi']['revision'],'Group form and removal link bound to different snapshots');
    }
    $groupComparisons++;return $expected;
};
$compareGroups('legacy offer without explicit groups');
$insertGroup=$pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,title,is_enabled,service_group_kind,service_group_id,service_group_order,service_group_terms,service_group_deleted_token,data_json) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
foreach([
    [16000,9940,null,'LTL & historisch',1,'ltl',null,20,0,null,'{"saved_price":123.45}'],
    [16001,9940,null,str_repeat('Lange Lagergruppe ',8),1,'warehouse',null,10,0,null,'{}'],
    [16002,9940,null,'Gleiche Reihenfolge',1,'spot',null,10,0,null,'{}'],
    [16003,9940,null,'Entfernte Gruppe',0,'custom',null,0,0,'synthetic-restore','{"historical":true}'],
    [16004,9940,null,'Nicht wiederherstellbar',0,'air',null,0,0,null,'{}'],
    [16005,9940,null,'Bedingung bleibt zugeordnet',1,null,16000,99,1,null,'{"text":"saved"}'],
    [16006,9940,null,'Deaktiviertes Kind',0,null,16003,2,0,'synthetic-child','{}'],
    [16007,9943,null,'FOREIGN GROUP',1,'sea',null,0,0,null,'{}'],
    [16008,9943,null,'FOREIGN DELETED',0,'sea',null,0,0,'foreign-token','{}'],
    [16009,9941,null,'OTHER OFFER',1,'ftl',null,0,0,null,'{}'],
] as $row)$insertGroup->execute($row);
$groups=$compareGroups('active, deleted, historic children, foreign offer and ordering');
repairAssert(array_column($groups['groups'],'id')===[16001,16002,16000]&&array_column($groups['deleted'],'id')===[16003],'Group/deletion/order boundary not exercised');
repairAssert(!str_contains(serialize($groups),'FOREIGN')&&!str_contains(serialize($groups),'foreign-token')&&!str_contains(serialize($groups),'OTHER OFFER'),'Foreign group data leaked');
$revision=$groups['revision'];
$pdo->exec("UPDATE offer_block_instances SET content='historical changed child' WHERE id=16006");
repairAssert($compareGroups('inactive child changes optimistic revision')['revision']!==$revision,'Disabled child omitted from revision');
// Shared global catalog: a definition without tenant registration remains available by user decision.
$pdo->exec("INSERT INTO offer_blocks(id,name,code,block_type) VALUES(16100,'Global group defaults','synthetic.group.defaults','text')");
$pdo->exec("UPDATE offer_blocks SET service_group_kinds='[\"sea\",\"air\"]',service_group_terms=1 WHERE id=16100");
$groups=$compareGroups('explicit shared catalog kinds and terms');
repairAssert(($groups['catalog'][16100]??null)===['kinds'=>['sea','air'],'terms'=>true],'Explicit catalog defaults missing');
$setGroupEdit(0);repairAssert(!$compareGroups('view only',false)['canEdit'],'Read-only actor offered editing');$setGroupEdit(1);
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9940");
repairAssert(!$compareGroups('locked offer',false)['canEdit'],'Locked offer offered editing');
$pdo->exec("UPDATE offers SET status='draft' WHERE id=9940");
$_ENV['OFFER_SERVICE_GROUPS']='0';repairAssert($compareGroups('feature disabled')===[],'Disabled feature appeared active');$_ENV['OFFER_SERVICE_GROUPS']='1';
$pdo->exec('ALTER TABLE offer_block_template_sets RENAME COLUMN service_groups_json TO unavailable_service_groups_json');
try{repairAssert($compareGroups('incomplete schema')===[],'Incomplete group schema appeared ready');}
finally{$pdo->exec('ALTER TABLE offer_block_template_sets RENAME COLUMN unavailable_service_groups_json TO service_groups_json');}
foreach([9943,9944] as $id)$fails(fn()=>$readGroups(1,$w,$id));$fails(fn()=>$readGroups(1,$g,9940));
try{$reader->data(1,$w,9940);throw new RuntimeException('No snapshot accepted');}catch(LogicException){}
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readGroups());}finally{$_ENV['TENANT_OFFER_READS']='1';}
// Invalid catalog must not yield partial groups or a fabricated valid revision.
$pdo->exec("UPDATE offer_blocks SET service_group_kinds='invalid json' WHERE id=16100");
try{try{$readGroups();throw new RuntimeException('Invalid catalog accepted');}catch(JsonException){}}
finally{$pdo->exec("UPDATE offer_blocks SET service_group_kinds='[\"sea\",\"air\"]' WHERE id=16100");}
// Same snapshot for rights, group rows, deleted tokens and revision, on two real connections.
$before=$readGroups();
OfferOverviewTestPdo::$beforeHeader=static function() use($other,$w):void {
    $other->beginTransaction();
    try {
        $other->exec("UPDATE offer_block_instances SET title='CHANGED GROUP' WHERE id=16000");
        $other->exec("UPDATE offer_block_instances SET service_group_deleted_token='changed-token' WHERE id=16003");
        $other->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
        $other->commit();
    }catch(Throwable $e){$other->rollBack();throw $e;}
};
$during=$overview->data(1,$w,9940);
repairAssert($during['serviceGroupUi']===$before['serviceGroupUi'],'Mixed group/revision/permission generations');
$after=$readGroups()['serviceGroupUi'];
repairAssert(!$after['canEdit']&&$after['revision']!==$before['serviceGroupUi']['revision']&&$after['groups'][2]['title']==='CHANGED GROUP'&&$after['deleted'][0]['service_group_deleted_token']==='changed-token','Next group snapshot stale');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert($readGroups()['serviceGroupUi']['canEdit'],'Global Sysadmin denied by missing membership or individual denial');
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9940");repairAssert(!$readGroups()['serviceGroupUi']['canEdit'],'Sysadmin bypassed technical offer lock');
$pdo->exec("UPDATE offers SET status='draft' WHERE id=9940");
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readGroups());
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readGroups());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupEdit(1);
echo "Offer service groups: $groupComparisons exact current-server references, active/deleted/history ordering and revisions, shared catalog, read-only/global-PDO boundaries, foreign offer/tenant, live Sysadmin/account/role, locks and two-connection snapshot passed.\n";
