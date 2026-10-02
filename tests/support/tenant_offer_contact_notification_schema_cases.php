<?php
// Included only in the guarded synthetic MariaDB workflow. Preserve legacy rows.
$pdo->exec("INSERT INTO tenant_offer_approval_notifications(tenant_id,offer_id,actor_id,recipient_user_id,workflow_request_key,event_type,status,recipient,subject,body_sha256) VALUES($w,1,1,1,REPEAT('e',32),'requested','sent','old@example.invalid','Historical proof',REPEAT('f',64))");
$oldNotice=$pdo->query('SELECT * FROM tenant_offer_approval_notifications')->fetch();
$oldHistory=(new App\Tenancy\TenantOfferApprovalNotification($pdo))->history($w,1);
repairAssert(count($oldHistory)===1,'History failed on unmigrated schema');
$pdo->beginTransaction();
try{(new App\Tenancy\TenantOfferApprovalNotification($pdo))->plan(1,$w,1,'request','requested',str_repeat('d',32));throw new RuntimeException('Missing contact schema silently omitted mail');}catch(DomainException $e){repairAssert(str_contains($e->getMessage(),'Schemaerweiterung'),'Missing schema had no clear error');}finally{$pdo->rollBack();}
$beforeContactSchema=[];
foreach(['offers','offer_approvals','tenant_user_roles','tenant_user_action_overrides','tenant_workspace_releases'] as $table)$beforeContactSchema[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
$contactMigration=file_get_contents(dirname(__DIR__,2).'/_database/staged/tenant-offer-contact-notifications/offer_contact_notifications_01.sql');
foreach([1,2] as $attempt){
 foreach(App\Database\MigrationRunner::splitStatements($contactMigration) as $sql)$pdo->exec($sql);
 $after=$pdo->query('SELECT * FROM tenant_offer_approval_notifications')->fetch();
 repairAssert(array_intersect_key($after,$oldNotice)===$oldNotice&&$after['recipient_contact_id']===null&&$after['approval_entry_id']===null,'Migration rewrote old notification');
 foreach($beforeContactSchema as $table=>$rows)repairAssert($pdo->query('SELECT * FROM '.$table)->fetchAll()===$rows,'Contact schema changed '.$table);
}
$pdo->exec("DELETE FROM tenant_offer_approval_notifications WHERE workflow_request_key=REPEAT('e',32)");
echo "Contact notification schema: old data, repeated online DDL, recipient keys and permissions preserved.\n";
