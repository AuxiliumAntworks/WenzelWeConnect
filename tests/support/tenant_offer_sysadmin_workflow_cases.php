<?php
// Real workflow/archive/outbox services, injected synthetic PDF and in-memory transport only.
// Historical fixture DDL must be upgraded to the already deployed global-actor schema.
foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/366_global_sysadmin_actors.sql')) as $sql) { $pdo->exec($sql); }
$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
$pdo->exec("UPDATE offers SET status='review',approval_status='rejected',sent_at=NULL WHERE id=1");
$notificationTransport->fail=false;
$run('request',['approver_contact_ids'=>[11,12],'approval_mode'=>'all']);
$sysRoot=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
$sysKey=bin2hex(random_bytes(16));
$sysVersion=$approval->version(3,$w,1,'approve');
$sysData=static function()use($pdo,$fileCount,$notificationTransport):array {
    return [$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),
        $pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll(),
        (int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn(),
        (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn(),
        (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_approval_notifications')->fetchColumn(),
        $fileCount(),count($notificationTransport->messages)];
};
$pdo->exec("UPDATE offers SET title='Changed PDF basis for Sysadmin' WHERE id=1");
$beforeSys=$sysData();
$conflict(fn()=>$flow->execute(3,$w,1,'approve',$approval->version(3,$w,1,'approve'),$sysKey,[]));
repairAssert($beforeSys===$sysData(),'Sysadmin bypassed immutable PDF business hash or rollback');
$pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$sysRoot['title']]);
$beforeSys=$sysData();
$pdo->exec("CREATE TRIGGER sysadmin_workflow_audit_failure BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic Sysadmin archive rollback'");
try{$flow->execute(3,$w,1,'approve',$sysVersion,$sysKey,[]);throw new RuntimeException('Sysadmin archive audit failure swallowed');}catch(PDOException){}
repairAssert($beforeSys===$sysData(),'Audit failure left Sysadmin archive, notification or decision');
$pdo->exec('DROP TRIGGER sysadmin_workflow_audit_failure');
repairAssert($flow->execute(3,$w,1,'approve',$sysVersion,$sysKey,['approval_note'=>'Synthetic Sysadmin decision'])==='approved','Sysadmin workflow did not approve');
$sysDocument=(int)$pdo->query('SELECT document_id FROM tenant_offer_approval_documents WHERE offer_id=1')->fetchColumn();
$pdo->beginTransaction();
try { repairAssert((new App\Tenancy\TenantOfferArchive($pdo,$root))->forWorkflow(3,$w,1,$sysDocument,'approval.approve')===$binary,'Sysadmin approval changed archived PDF bytes'); } finally { $pdo->rollBack(); }
$sysNotice=$pdo->prepare("SELECT COUNT(*) FROM tenant_offer_approval_notifications WHERE workflow_request_key=? AND actor_id=3 AND event_type='granted'");$sysNotice->execute([$sysKey]);
repairAssert((int)$sysNotice->fetchColumn()>0,'Sysadmin approval did not plan standard notifications');
$afterSys=$sysData();
$conflict(fn()=>$flow->execute(3,$w,1,'approve',$sysVersion,$sysKey,[]));
repairAssert($afterSys===$sysData(),'Sysadmin retry duplicated decision/archive/notification');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');
echo "Sysadmin operational approval: requested PDF integrity, atomic archive/outbox rollback, unchanged approved bytes, normal notification plan and retry protection passed.\n";
