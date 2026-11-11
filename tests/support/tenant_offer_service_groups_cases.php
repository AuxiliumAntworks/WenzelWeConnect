<?php
require __DIR__.'/OfferServiceGroupMutationReference.php';
use App\Services\OfferServiceGroupService as GroupWriter;
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['OFFER_SERVICE_GROUPS']='1';
$addGroupColumns=static function(string $table,array $columns) use($pdo):void {
    $known=array_column($pdo->query('SHOW COLUMNS FROM '.$table)->fetchAll(),'Field');
    foreach($columns as $column=>$type)if(!in_array($column,$known,true))$pdo->exec('ALTER TABLE '.$table.' ADD `'.$column.'` '.$type);
    App\Core\DatabaseSchema::cachedColumns($pdo,$table,true);
};
$addGroupColumns('offer_companies',['service_scope'=>'VARCHAR(40) DEFAULT "all"']);
$addGroupColumns('offer_blocks',['code'=>'VARCHAR(100)','name'=>'VARCHAR(100)','default_title'=>'VARCHAR(100)','default_content'=>'TEXT','config_json'=>'TEXT','group_code'=>'VARCHAR(100)','is_active'=>'INT DEFAULT 0','block_type'=>'VARCHAR(40)','sort_order'=>'INT DEFAULT 10']);
$addGroupColumns('offer_block_template_sets',['name'=>'VARCHAR(100)','is_active'=>'INT DEFAULT 0']);
$addGroupColumns('offer_block_instances',['block_id'=>'INT','block_code'=>'VARCHAR(100)','content'=>'LONGTEXT','page_hint'=>'VARCHAR(100)','group_code'=>'VARCHAR(100)','structure_area'=>'VARCHAR(100)','structure_parent_id'=>'INT','display_number'=>'VARCHAR(40)','created_by'=>'INT','updated_by'=>'INT','updated_at'=>'DATETIME','created_at'=>'DATETIME','edit_status'=>'VARCHAR(40)']);
$pdo->exec('ALTER TABLE offer_block_instances MODIFY id INT AUTO_INCREMENT');
$pdo->exec(file_get_contents(dirname(__DIR__,2).'/_database/migrations/398_offer_service_groups.sql'));
foreach(['offer_block_instances','offer_blocks','offer_block_template_sets'] as $t)App\Core\DatabaseSchema::cachedColumns($pdo,$t,true);
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_template_items(id INT PRIMARY KEY,template_id INT,block_id INT,sort_order INT)');
foreach(['offer_block_categories','offer_templates','offer_sections','offer_documents','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $t)$pdo->exec('CREATE TABLE IF NOT EXISTS '.$t.'(id INT PRIMARY KEY)');
$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,approval_status,offer_company_id) VALUES(17000,$w,1,'GROUP-OWN','Own','draft','not_requested',1),(17001,$g,1,'GROUP-FOREIGN','Foreign','draft','not_requested',1),(17002,$w,1,'GROUP-UNASSIGNED','Unassigned','draft','not_requested',1),(17003,$w,1,'GROUP-HIDDEN','Hidden','draft','not_requested',1)");
$pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=17003; INSERT INTO tenant_offer_assignments VALUES($w,17000,1),($g,17001,1),($w,17003,1)");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('company',1,$w) ON DUPLICATE KEY UPDATE owner_tenant_id=$w");
$setGroupRight=static function(int $v) use($pdo,$w):void{$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',$v) ON DUPLICATE KEY UPDATE is_allowed=$v");};$setGroupRight(1);
$libs=[17100=>['logistics.services','Group'],17101=>['warehouse.logistics','Warehouse'],17102=>['custom.text.universal','Universal'],17103=>['terms.conditions','Terms'],17104=>['intro.signature','Intro'],17105=>['cover.customer','Cover'],17106=>['custom.text.lvs_versicherung','LVS']];
$insert=$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,sort_order) VALUES(?,?,?,?,?,\'{}\',\'{}\',\'general\',1,\'text\',10)');
foreach($libs as $id=>[$code,$title])$insert->execute([$id,$code,$title,$title,'Default '.$title]);
$plan=[['kind'=>'warehouse','title'=>'Saved plan','block_ids'=>[17101,17103]],['kind'=>'ftl','block_ids'=>[17102,17103]]];
$pdo->prepare('INSERT INTO offer_block_template_sets(id,name,is_active,service_groups_json) VALUES(17200,"Explicit",1,?),(17201,"Legacy",1,NULL)')->execute([json_encode($plan)]);
$pdo->exec('INSERT INTO offer_block_template_items VALUES(17200,17201,17101,10),(17201,17201,17103,20)');
$writer=new GroupWriter($pdo);$reference=new App\Services\OfferServiceGroupMutationReference($pdo);
$seed=$pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,is_enabled,edit_status,service_group_kind,service_group_id,service_group_order,service_group_terms,service_group_deleted_token,structure_parent_id) VALUES(?,?,?,?,?,?,?,10,10,?,"complete",?,?,?,?,?,?)');
$seedRows=[
 [170100,17000,17100,'logistics.services','Saved warehouse','KEEP','{"price":"42.91"}',1,'warehouse',null,10,0,null,null],
 [170101,17000,17100,'logistics.services','Saved FTL','KEEP','{}',1,'ftl',null,20,0,null,null],
 [170102,17000,17101,'warehouse.logistics','Child','KEEP','{"custom":true}',1,null,170100,10,0,null,170100],
 [170103,17000,17102,'custom.text.universal','Universal child','KEEP','{}',1,null,170100,20,0,null,170100],
 [170104,17000,17103,'terms.conditions','Assigned terms','KEEP','{}',1,null,170100,30,1,null,170100],
 [170105,17000,17102,'custom.text.universal','Disabled history','KEEP','{broken historical json',0,null,null,0,0,null,null],
 [170106,17000,17100,'logistics.services','Legacy group','KEEP','{"logistics_child_ids":[170107]}',1,null,null,0,0,null,null],
 [170107,17000,17106,'custom.text.lvs_versicherung','Legacy LVS','KEEP','{}',1,null,null,0,0,null,170106],
];
$seed->execute([170200,17001,17100,'logistics.services','FOREIGN','FOREIGN','{}',1,'warehouse',null,10,0,null,null]);
$seed->execute([170201,17001,17101,'warehouse.logistics','FOREIGN CHILD','FOREIGN','{}',1,null,170200,10,0,null,170200]);
$setupGroups=static function(bool $empty=false) use($pdo,$seed,$seedRows):void {
    $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=17000; DELETE FROM offer_service_group_events WHERE offer_id=17000');
    if(!$empty)foreach($seedRows as $row)$seed->execute($row);
    $pdo->exec('ALTER TABLE offer_block_instances AUTO_INCREMENT=1; ALTER TABLE offer_service_group_events AUTO_INCREMENT=1');
    $pdo->exec("UPDATE offers SET status='draft',sent_at=NULL,approval_status='not_requested',hidden_at=NULL WHERE id=17000");
};
$groupState=static function() use($pdo):array {return ['rows'=>$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'events'=>$pdo->query('SELECT * FROM offer_service_group_events ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)];};
$globalState=static function() use($pdo):string {$r=[];foreach(['offers','offer_blocks','offer_block_template_sets','offer_settings','tenant_offer_resources','tenant_offer_resource_grants'] as $t)$r[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);return serialize($r);};
$runGroups=static function(string $action,array $input=[],int $actor=1,?int $tenant=null,int $offer=17000,?string $revision=null) use($writer,$pdo,$w):array {
    $GLOBALS['group_forbid_global_pdo']=true;GroupMutationTestPdo::$forbidDdl=true;
    try{return $writer->mutateForTenant($actor,$tenant??$w,$offer,$revision??GroupWriter::revision($writer->rows($offer)),$action,$input);}
    finally{$GLOBALS['group_forbid_global_pdo']=false;GroupMutationTestPdo::$forbidDdl=false;}
};
$normalizeTokens=static function(mixed $value) use(&$normalizeTokens):mixed {
    if(is_array($value))return array_map($normalizeTokens,$value);
    if(is_string($value))return preg_replace('/[a-f0-9]{48}/','<undo>',$value);
    return $value;
};
$pdo->exec('SET timestamp=1791882000');$groupCases=0;
foreach([
 ['create',['kind'=>'sea','title'=>'Neue Gruppe'],false],
 ['create',['kind'=>'warehouse','existing_group_id'=>170106],false],
 ['assign',['block_id'=>170103,'group_id'=>170101],false],
 ['assign',['block_id'=>170103,'group_id'=>170106,'before_id'=>0],false],
 ['move_group',['group_id'=>170101,'before_id'=>170100],false],
 ['delete',['group_id'=>170100],false],
 ['restore',['undo_token'=>str_repeat('a',48)],false],
 ['remove_legacy',['group_id'=>170106],false],
 ['template',['template_id'=>17200],false],
 ['template',['template_id'=>17201],false],
 ['load_block',['block_id'=>17101,'group_id'=>170100],false],
 ['load_block',['block_id'=>17104],false],
 ['create',['kind'=>'sea'],true],
 ['template',['template_id'=>17200],true],
] as [$action,$input,$empty]) {
    $prepare=static function() use($setupGroups,$pdo,$action,$empty):void {
        $setupGroups($empty);
        if($action==='restore')$pdo->exec("UPDATE offer_block_instances SET is_enabled=0,service_group_deleted_token=REPEAT('a',48) WHERE id=170100 OR (offer_id=17000 AND service_group_id=170100)");
    };
    $prepare();$_ENV['TENANT_OFFER_READS']='0';$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
    try{$result=$reference->mutate(1,17000,GroupWriter::revision($writer->rows(17000)),$action,$input);$expected=$groupState();}
    finally{$_ENV['TENANT_OFFER_READS']='1';$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');}
    $prepare();$globals=$globalState();$actual=$runGroups($action,$input);
    repairAssert($normalizeTokens($actual)===$normalizeTokens($result)&&$normalizeTokens($groupState())===$normalizeTokens($expected),'Current server mutation differs: '.$action.' empty='.(int)$empty);
    repairAssert($globalState()===$globals,'Mutation changed globals/catalogs/offer data');$groupCases++;
}
$setupGroups();
$rejectGroups=static function(callable $action,string $message) use($groupState):void {
    $before=$groupState();$failed=false;
    try{$action();}catch(DomainException|PDOException|LogicException $e){$failed=true;}
    repairAssert($failed&&$before===$groupState(),$message);
};
foreach([
 ['assign',['block_id'=>170201,'group_id'=>170100]],['assign',['block_id'=>170102,'group_id'=>170200]],
 ['move_group',['group_id'=>170100,'before_id'=>170200]],['delete',['group_id'=>170200]],
 ['create',['kind'=>'sea','existing_group_id'=>170200]],['assign',['block_id'=>170102,'group_id'=>170101]],
 ['load_block',['block_id'=>17101,'group_id'=>170101]],['restore',['undo_token'=>str_repeat('b',48)]],
] as [$action,$input])$rejectGroups(fn()=>$runGroups($action,$input),'Foreign child/invalid workflow accepted');
$missingGroupState=$groupState();
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17101]),'Tenant load inferred a group');
repairAssert($groupState()===$missingGroupState,'Missing tenant group changed data or events');
foreach([[$g,17000],[$w,17001],[$w,17002],[$w,17003]] as [$tenant,$offer])$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea'],1,$tenant,$offer),'Tenant/object/hidden boundary failed');
$oldRevision=GroupWriter::revision($writer->rows(17000));$runGroups('move_group',['group_id'=>170101,'before_id'=>170100]);
$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea'],1,$w,17000,$oldRevision),'Stale revision committed');
$setupGroups();$deleted=$runGroups('delete',['group_id'=>170100]);$runGroups('restore',['undo_token'=>$deleted['undo_token']]);
$rejectGroups(fn()=>$runGroups('restore',['undo_token'=>$deleted['undo_token']]),'Restore replay accepted');
$setGroupRight(0);$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Read-only actor wrote');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$runGroups('create',['kind'=>'sea']);
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Locked Sysadmin wrote');
$pdo->exec("UPDATE users SET status='active' WHERE id=1; DELETE FROM user_roles WHERE user_id=1 AND role_id=90");
$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Revoked Sysadmin wrote');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
foreach(['sent','accepted','archived'] as $status){$pdo->prepare('UPDATE offers SET status=? WHERE id=17000')->execute([$status]);$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Offer lock bypassed');}
$setupGroups();$pdo->exec("UPDATE offers SET approval_status='approved' WHERE id=17000");$runGroups('move_group',['group_id'=>170101,'before_id'=>170100]);
$setupGroups();$_ENV['OFFER_SERVICE_GROUPS']='0';$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Disabled group feature wrote');$_ENV['OFFER_SERVICE_GROUPS']='1';
$_ENV['TENANT_OFFER_READS']='0';$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Disabled tenant mode wrote');$_ENV['TENANT_OFFER_READS']='1';
$pdo->beginTransaction();try{$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Ambient transaction accepted');}finally{$pdo->rollBack();}
// Global definitions do not authorize restricted references materialized by a load.
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='tariff' AND resource_id=2");
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=2 AND tenant_id=$w");
$pdo->exec("UPDATE offer_blocks SET default_data_json='{\"tariff_set_id\":2}' WHERE id=17102");
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17102,'group_id'=>170101]),'Foreign embedded tariff copied');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',2,$w,1,NOW()) ON DUPLICATE KEY UPDATE created_by=1");
$runGroups('load_block',['block_id'=>17102,'group_id'=>170101]);
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=2 AND tenant_id=$w");
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17102,'group_id'=>170101]),'Revoked embedded tariff copied');
$pdo->exec("UPDATE offer_blocks SET default_data_json='{\"contact_child_ids\":[170201]}' WHERE id=17102");
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17102,'group_id'=>170101]),'Foreign embedded instance copied');
$pdo->exec("UPDATE offer_blocks SET default_data_json='{}' WHERE id=17102");
$pdo->exec("CREATE TRIGGER group_event_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic event failure'");
try{$rejectGroups(fn()=>$runGroups('template',['template_id'=>17200]),'Audit failure left partial template');}finally{$pdo->exec('DROP TRIGGER group_event_failure');}
// A revocation inside the transaction after mutation must be caught by the final check.
GroupMutationTestPdo::$beforeEvent=static function(PDO $db) use($w):void {$db->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");};
$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Final authorization missing');
repairAssert((int)$pdo->query("SELECT is_allowed FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'")->fetchColumn()===1,'Rollback lost permission state');
// Second connection cannot commit revocation in the middle of a serializable write.
$otherGroup=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$otherGroup->exec('SET SESSION innodb_lock_wait_timeout=1');$blocked=false;
GroupMutationTestPdo::$beforeEvent=static function() use($otherGroup,$w,&$blocked):void {
    try{$otherGroup->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");}
    catch(PDOException $e){repairAssert((int)($e->errorInfo[1]??0)===1205,'Unexpected competing connection error');$blocked=true;}
};
$runGroups('move_group',['group_id'=>170101,'before_id'=>170100]);repairAssert($blocked,'Concurrent rights change was not serialized');
$otherGroup->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
$rejectGroups(fn()=>$runGroups('create',['kind'=>'sea']),'Next request ignored committed revocation');$setGroupRight(1);
$pdo->exec('SET timestamp=DEFAULT');
echo "Tenant group mutations: $groupCases exact current-server comparisons; all eight actions, defaults/legacy adoption/templates, immutable historical content, stale revision/replay, foreign child/tenant/object, Sysadmin/account/roles, existing locks, shared catalog with embedded-reference grants, atomic audit rollback and two-connection authorization serialization passed.\n";

// Explicit destination/freight ordering uses the tenant's authorized structure snapshot.
$setupGroups();
$pdo->exec("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'structure_rule',id,$w FROM offer_structure_rules ON DUPLICATE KEY UPDATE owner_tenant_id=$w");
foreach([17107=>['route.destinations','Destination'],17108=>['freight.table','Freight']] as $id=>[$code,$title]){
    $insert->execute([$id,$code,$title,$title,'Preserved']);
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',$id,$w)");
}
foreach([[170110,17107,'route.destinations',10],[170111,17107,'route.destinations',20],[170112,17108,'freight.table',30],[170113,17108,'freight.table',40]] as [$id,$library,$code,$order]){
    $seed->execute([$id,17000,$library,$code,$code,'KEEP','{}',1,null,170101,$order,0,null,170101]);
}
$runGroups('assign',['block_id'=>170111,'group_id'=>170101,'before_id'=>170113]);
$pairRows=array_values(array_filter($writer->rows(17000),fn($row)=>(int)$row['id']===170101 || (int)($row['service_group_id']??0)===170101));
$pdo->beginTransaction();$pairRules=(new \App\Tenancy\TenantOfferStructureRules($pdo))->capture($w);$pdo->rollBack();
$orderedPair=\App\Services\OfferBlockOrderingService::prepareInstances($pairRows,new \App\Services\OfferStructureLayout($pairRules));
repairAssert(array_column($orderedPair,'id')===[170101,170110,170112,170111,170113],'Tenant destination/freight order reverted');
$rejectGroups(fn()=>$runGroups('assign',['block_id'=>170111,'group_id'=>170200]),'Pair reorder crossed tenants');
echo "PASS: tenant destination/freight ordering with captured rules, no global connection or schema writes, foreign target rejected.\n";

$runGroups('move_arrow',['block_id'=>170111,'direction'=>'up']);
$pdo->beginTransaction();$arrowLayout=\App\Services\OfferManualOrder::layout($pdo,$w);$pdo->rollBack();
$arrowRows=array_values(array_filter($writer->rows(17000),fn($r)=>(int)$r['is_enabled']===1));
$arrowIds=array_column(\App\Services\OfferBlockOrderingService::prepareInstances($arrowRows,$arrowLayout),'id');
repairAssert(array_search(170111,$arrowIds)<array_search(170112,$arrowIds),'Tenant arrow order reverted');
$rejectGroups(fn()=>$runGroups('move_arrow',['block_id'=>170201,'direction'=>'up']),'Foreign tenant arrow accepted');
echo "Tenant arrow ordering: authorized captured rules, save/reload and foreign target rejection passed.\n";

require __DIR__.'/tenant_destination_group_choice_cases.php';

// Nutzerauftrag 10.11.2026: Fälle zum Kopieren einer Leistungsgruppe über den Schreibtisch.
if(defined('TENANT_OFFER_GROUP_COPY_TEST'))require __DIR__.'/tenant_offer_service_group_copy_cases.php';
