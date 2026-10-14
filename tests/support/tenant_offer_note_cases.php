<?php
declare(strict_types=1);
// Run inside the synthetic workflow database before the other cases mutate its scope.
foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/150_offer_notes.sql')) as $sql) $pdo->exec($sql);
$pdo->exec('CREATE TABLE audit_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(120),ip_address VARCHAR(64) NULL,user_agent VARCHAR(500) NULL,message TEXT NULL,new_data LONGTEXT NULL,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.notes.create',1)");
$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value) { $oldEnv[$key]=$_ENV[$key]??null; $_ENV[$key]=$value; }
try {
    $notes=new App\Tenancy\TenantOfferNote($pdo);
    $reject=static function(callable $call,string $expected):void {
        try{$call();}catch(Throwable $e){repairAssert($e instanceof $expected,'Unexpected note rejection '.get_class($e).': '.$e->getMessage());return;}
        throw new RuntimeException('Expected note rejection '.$expected);
    };
    $id=$notes->create(1,$w,1,'Größe &amp; Süd<br>Straße','127.0.0.1','Synthetic test');
    $row=$pdo->query('SELECT * FROM offer_notes WHERE id='.$id)->fetch();
    repairAssert((int)$row['offer_id']===1 && (int)$row['user_id']===1 && $row['note_text']==="Größe & Süd\nStraße",'Legacy note normalization/attribution changed');
    $audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    $auditedId=(new App\Tenancy\TenantOfferNote($audited))->create(1,$w,1,'AuditedPDO Notiz');
    repairAssert($auditedId>$id && (int)$pdo->query('SELECT COUNT(*) FROM offer_notes WHERE id='.$auditedId)->fetchColumn()===1,'AuditedPDO note identity lost');
    $event=$pdo->query('SELECT * FROM audit_logs WHERE event_type="offer.note.created"')->fetch();
    repairAssert($event && (int)$event['user_id']===1 && (int)$event['entity_id']===1 && (int)(json_decode($event['new_data'],true)['note_id']??0)===$id,'Note event not stored atomically');
    // The old append-only note action also stays available after send/approval; no edit lock is inferred.
    $pdo->exec("UPDATE offers SET sent_at=NOW(),approval_status='approved' WHERE id=1");
    $lockedId=$notes->create(1,$w,1,'Nach Versand');
    repairAssert($lockedId>$id,'Existing post-send note behavior was narrowed');
    $pdo->exec('UPDATE offers SET sent_at=NULL,approval_status=NULL WHERE id=1');
    $before=(int)$pdo->query('SELECT COUNT(*) FROM offer_notes')->fetchColumn();
    foreach ([3,4,5,6] as $other) $reject(fn()=>$notes->create(1,$w,$other,'Forbidden'),DomainException::class);
    foreach (['',"bad\x00text"] as $invalid) $reject(fn()=>$notes->create(1,$w,1,$invalid),InvalidArgumentException::class);
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.notes.create',0)");
    $reject(fn()=>$notes->create(1,$w,1,'Denied'),DomainException::class);
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");
    $reject(fn()=>$notes->create(1,$w,1,'Role revoked'),DomainException::class);
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE tenant_id=$w AND user_id=1");
    $reject(fn()=>$notes->create(1,$w,1,'Disabled'),DomainException::class);
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE tenant_id=$w AND user_id=1");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $reject(fn()=>$notes->create(1,$w,1,'Locked'),DomainException::class);
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("INSERT INTO roles VALUES(10,'sysadmin','Sysadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(3,10)');
    $sysId=$notes->create(3,$w,3,'Systemnotiz');
    repairAssert($sysId>$id,'Global Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    $reject(fn()=>$notes->create(3,$w,3,'After revocation'),DomainException::class);
    $pdo->exec("CREATE TRIGGER note_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit failure'");
    $reject(fn()=>$notes->create(1,$w,1,'Rollback'),PDOException::class);
    $pdo->exec('DROP TRIGGER note_audit_failure');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_notes')->fetchColumn()===$before+1,'Failed audit left note behind');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===$before+1,'Denied note wrote audit event');
    $pdo->exec("DELETE FROM tenant_role_action_permissions WHERE tenant_id=$w AND action_code='action.offers.notes.create'");
    echo "Offer note write: legacy text/event, tenant/object/scope, live revocation, Sysadmin without membership and atomic audit rollback passed.\n";
} finally {
    foreach($oldEnv as $key=>$value) { if($value===null)unset($_ENV[$key]); else $_ENV[$key]=$value; }
}
