<?php
// The enclosing MariaDB test owns a guarded disposable database.
$legacyAccess=new App\Tenancy\LeadRecordAccess($pdo,2,1);
$otherAccess=new App\Tenancy\LeadRecordAccess($pdo,2,2);
$repair=App\Services\LeadOutlookLegacyLinkRepairService::class;
$pdo->exec("INSERT INTO lead_outlook_inbox(id,user_id,binding_id,tenant_id,calendar_id,outlook_event_id,subject,status,converted_lead_id,created_at,updated_at) VALUES(20001,2,0,NULL,'legacy-calendar','legacy-event','Synthetic repair','converted',90001,NOW(),NOW())");
$pdo->exec("INSERT INTO leads(id,tenant_id,customer_id,responsible_user_id,created_by,lead_type_code,subject,source,source_reference,metadata_json,created_at,updated_at) VALUES(20001,1,1,2,2,'appointment','Synthetic legacy lead','outlook_import','legacy-event','{\"inbox_id\":20001}',NOW(),NOW())");
repairAssert($repair::resolve($pdo,90001,$otherAccess)===0,'Legacy link repair crossed tenant');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=2 AND tenant_id=1 AND scope_code='leads'");
repairAssert($repair::resolve($pdo,90001,$legacyAccess)===20001,'Read-only user could not follow existing legacy lead');
repairAssert((int)$pdo->query('SELECT converted_lead_id FROM lead_outlook_inbox WHERE id=20001')->fetchColumn()===90001,'Read-only repair persisted a change');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=2 AND tenant_id=1 AND scope_code='leads'");
$pdo->exec('UPDATE leads SET created_by=4 WHERE id=20001');
repairAssert($repair::resolve($pdo,90001,$legacyAccess)===0,'Legacy event ID resolved another source owner');
$pdo->exec('UPDATE leads SET created_by=2 WHERE id=20001');
repairAssert($repair::resolve($pdo,90001,$legacyAccess)===20001,'Authorized repair not persisted');
repairAssert((int)$pdo->query('SELECT converted_lead_id FROM lead_outlook_inbox WHERE id=20001')->fetchColumn()===20001,'Repair did not save real lead ID');

$otherUserInbox=new App\Services\LeadOutlookInboxAccess($pdo,4,new App\Tenancy\LeadRecordAccess($pdo,4,2));
$fails(fn()=>$otherUserInbox->item($globalItem),RuntimeException::class);
$pdo->exec('INSERT INTO user_roles VALUES(1,99)');
$adminInbox=new App\Services\LeadOutlookInboxAccess($pdo,1,new App\Tenancy\LeadRecordAccess($pdo,1,2));
repairAssert((int)$adminInbox->item($globalItem)['user_id']===2,'Global sysadmin needed source-user membership');
$pdo->exec('UPDATE lead_outlook_inbox SET status="pending" WHERE id='.$globalItem);
$adminInbox->ignore($globalItem);
repairAssert($pdo->query('SELECT status FROM lead_outlook_inbox WHERE id='.$globalItem)->fetchColumn()==='ignored','Sysadmin could not update another user inbox record');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$fails(fn()=>$adminInbox->item($globalItem),RuntimeException::class);
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=99');
$fails(fn()=>$adminInbox->item($globalItem),RuntimeException::class);
echo "Outlook legacy repair and direct inbox access: tenant/source-owner matching, read-only redirect, authorized repair and live global sysadmin passed.\n";
