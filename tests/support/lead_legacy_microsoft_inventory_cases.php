<?php
// Only the enclosing, guarded synthetic MariaDB fixture is used.
App\Services\LeadMailImportSchemaService::ensure($pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/390_lead_mail_source_context.sql'))as$sql)$pdo->exec($sql);
$pdo->exec("UPDATE leads SET outlook_calendar_id='same-calendar',outlook_event_id='legacy-event',responsible_user_id=4 WHERE id=20001");
$pdo->exec("UPDATE lead_outlook_inbox SET calendar_id='same-calendar' WHERE id=20001");
$pdo->exec("INSERT INTO leads(id,tenant_id,customer_id,responsible_user_id,created_by,lead_type_code,subject,source,outlook_calendar_id,outlook_event_id,created_at,updated_at) VALUES
    (20002,1,1,4,4,'appointment','Synthetic manual','manual','same-calendar','manual-event',NOW(),NOW()),
    (20003,2,1,2,2,'appointment','Synthetic foreign','manual','same-calendar','foreign-event',NOW(),NOW()),
    (20004,NULL,1,2,2,'appointment','Synthetic unowned','manual','same-calendar','unowned-event',NOW(),NOW())");
$pdo->exec("INSERT INTO lead_calendar_sync_states(user_id,binding_id,calendar_id,delta_link,created_at,updated_at) VALUES(2,0,'same-calendar','synthetic-private-cursor',NOW(),NOW())");
$pdo->exec("INSERT INTO lead_calendar_subscriptions(user_id,binding_id,calendar_id,client_state,created_at,updated_at) VALUES(2,0,'same-calendar','synthetic-private-state',NOW(),NOW())");
$pdo->exec("INSERT INTO lead_email_imports(lead_id,user_id,source_connection_id,source_mailbox_id,graph_message_id,body_text,imported_at) VALUES(20001,2,11,2,'private-message','private-body',NOW())");
// Production uses unicode_ci for connections and general_ci for explicit bindings.
// SQL preparation must work across those collations, even when no candidate exists.
$pdo->exec('ALTER TABLE user_m365_connections MODIFY tenant_id VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, MODIFY microsoft_user_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('ALTER TABLE tenant_lead_microsoft_bindings MODIFY provider_tenant_id VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL, MODIFY provider_user_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
$inventory=new App\Services\LeadLegacyMicrosoftInventory($pdo);
$requestCount=count($transport->requests);
$before=$pdo->query('SELECT id,outlook_binding_id,tenant_id,responsible_user_id,updated_at FROM leads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
try{
    $page=$inventory->page('lead',20000,2);$items=$page['items'];
    repairAssert(count($items)===2 && $page['next_after']===20002,'Legacy inventory pagination changed');
    repairAssert($items[0]['origin_user_id']===2 && $items[0]['origin_evidence']==='converted_inbox','Legacy inventory followed changed responsible person');
    repairAssert(array_map('intval',array_column($items[0]['candidates'],'id'))===[(int)$wenzelBinding['id']],'Legacy inventory mixed accounts or tenants');
    repairAssert($items[1]['origin_user_id']===null && $items[1]['state']==='requires_source_verification','Current responsible person was treated as proven source');
    $next=$inventory->page('lead',$page['next_after'],2)['items'];
    repairAssert($next[0]['state']==='foreign_tenant' && $next[1]['state']==='lead_owner_missing','Foreign/unassigned legacy records were proposed for reassignment');
    foreach(['inbox','follow_up','cursor','subscription','mail']as$kind){
        $result=$inventory->page($kind);
        repairAssert(!str_contains(json_encode($result),'private-') && !str_contains(json_encode($result),'private-body'),'Inventory exposed cursor, client state, mail IDs or content');
    }
    $pdo->commit();
}finally{if($pdo->inTransaction())$pdo->rollBack();}
$after=$pdo->query('SELECT id,outlook_binding_id,tenant_id,responsible_user_id,updated_at FROM leads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
repairAssert($before===$after && count($transport->requests)===$requestCount,'Read-only source inventory changed data or contacted Microsoft');
// Provider identities must retain the same exact-match rule as requireBinding().
foreach(['tenant_id','microsoft_user_id'] as $identityColumn){
    $pdo->beginTransaction();
    try{
        $pdo->exec('UPDATE user_m365_connections SET '.$identityColumn.'=UPPER('.$identityColumn.') WHERE id=11');
        repairAssert($inventory->page('lead',20000,1)['items'][0]['candidates']===[],'Inventory accepted a changed provider identity through case-insensitive comparison');
    }finally{$pdo->rollBack();}
}
echo "Legacy Microsoft inventory: read-only snapshot, bounded pages, original inbox owner, ambiguous manual origin and no network/content exposure passed.\n";
