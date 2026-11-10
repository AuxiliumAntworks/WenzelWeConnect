<?php
declare(strict_types=1);
// Included only by the guarded disposable MariaDB fixture (tests/tenant_offer_workflow_mariadb_test.php).

use App\Services\OfferStatusTransitionService as LegacyTransition;
use App\Tenancy\TenantOfferStatusTransition;

// Synthetic schema matching the delivered offer columns used by the status workflow.
$pdo->exec('DROP TABLE offer_statuses');
$pdo->exec("CREATE TABLE offer_statuses(status_key VARCHAR(40) PRIMARY KEY,label VARCHAR(100),sort_order INT,is_active TINYINT,is_final TINYINT,reminder_customer_enabled TINYINT,reminder_sales_enabled TINYINT,created_at DATETIME,updated_at DATETIME)");
App\Services\OfferStatusSchemaService::seed($pdo);
$pdo->exec("UPDATE offers SET approval_status='not_requested' WHERE approval_status IS NULL");
$pdo->exec("ALTER TABLE offers MODIFY approval_status VARCHAR(40) NOT NULL DEFAULT 'not_requested', ADD approval_mode ENUM('all','any') NOT NULL DEFAULT 'all', ADD approval_responsible_contact_id INT UNSIGNED NULL, ADD approval_requested_by INT UNSIGNED NULL, ADD approval_requested_at DATETIME NULL, ADD approval_decided_by INT UNSIGNED NULL, ADD approval_decided_at DATETIME NULL, ADD approval_note TEXT NULL, ADD rejection_reason_id INT UNSIGNED NULL, ADD rejection_reason_label VARCHAR(190) NULL, ADD rejection_note TEXT NULL, ADD rejected_at DATETIME NULL, ADD rejected_by INT NULL");
$pdo->exec("CREATE TABLE offer_rejection_reasons(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,label VARCHAR(190) NOT NULL,sort_order INT NOT NULL DEFAULT 100,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL)");
$pdo->exec("INSERT INTO offer_rejection_reasons VALUES(1,'Preis zu hoch',10,1,NOW(),NOW()),(2,'Inaktiv',20,0,NOW(),NOW())");
$pdo->exec("CREATE TABLE offer_approvals(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,contact_id INT,status VARCHAR(20))");
$pdo->exec("CREATE TABLE offer_documents(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(20),file_name VARCHAR(200),file_path TEXT,mime_type VARCHAR(80),file_size INT,created_by INT NULL,archive_event VARCHAR(30),offer_status_snapshot VARCHAR(30),sha256 CHAR(64),archived_at DATETIME,is_immutable TINYINT,created_at DATETIME)");
$pdo->exec("UPDATE offers SET approval_status='not_requested'");

$root=sys_get_temp_dir().'/tenant-offer-full-status-'.bin2hex(random_bytes(8));
mkdir($root,0700);
$pdfCalls=[];$pdfFail=false;
$pdf=function(int $actor,int $tenant,int $offer,string $action)use(&$pdfCalls,&$pdfFail):array{
    $pdfCalls[]=[$actor,$tenant,$offer,$action];
    if($pdfFail)throw new RuntimeException('Synthetic PDF failure');
    return ['binary'=>"%PDF-1.7\nsynthetic $offer\n%%EOF\n",'content_hash'=>str_repeat('a',64)];
};
$audits=[];
$audit=function(string $event,int $actor,string $offer,array $data)use(&$audits):void{$audits[]=[$event,$actor,$offer,$data];};
$service=new TenantOfferStatusTransition($pdo,$root,$pdf,$audit);
$legacyArchive=[];
$legacy=new LegacyTransition(function(PDO $pdo,int $offer,string $event,?int $actor)use(&$legacyArchive):void{$legacyArchive[]=[$offer,$event,$actor];});
$fields='status,updated_by,approval_status,approval_mode,approval_responsible_contact_id,approval_requested_by,approval_requested_at,approval_decided_by,approval_decided_at,approval_note,rejection_reason_id,rejection_reason_label,rejection_note,rejected_by,(rejected_at IS NOT NULL) rejected';
$row=static fn(int $id)=>$pdo->query("SELECT $fields FROM offers WHERE id=$id")->fetch();
$state=static fn()=>serialize([$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_offer_status_audit ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM offer_documents ORDER BY id')->fetchAll()]);
$reject=static function(callable $call,string $type=DomainException::class)use($state,&$audits):void{
    $before=$state();$auditCount=count($audits);
    try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof $type,'Unexpected status denial '.get_class($error).': '.$error->getMessage());}
    repairAssert($before===$state() && $auditCount===count($audits),'Denied status change altered data or audit');
};
// Legacy service writes its general audit through Database::pdo(); bind it to the synthetic database only.
$dbProperty=new ReflectionProperty(App\Core\Database::class,'pdo');$oldDb=$dbProperty->getValue();$dbProperty->setValue(null,$pdo);
$oldEnv=[];
$setEnv=static function(array $values)use(&$oldEnv):void{foreach($values as $key=>$value){if(!array_key_exists($key,$oldEnv))$oldEnv[$key]=$_ENV[$key]??null;if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}};
$tenantMode=['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'];
$legacyMode=['APP_ENV'=>'local','TENANT_OFFER_READS'=>null,'TENANT_WORKSPACE_UI'=>null];
// Same transition in the tenant path (offer 1) and the delivered legacy path (offer 2); results and rows must match.
$both=function(array $input)use($service,$legacy,$pdo,$setEnv,$tenantMode,$legacyMode,$w):array{
    $setEnv($legacyMode);$old=$legacy->update($pdo,$input+['offer_id'=>2],1);
    $setEnv($tenantMode);$new=$service->update(1,$w,1,$input);
    return [$new,$old];
};
try {
    $setEnv($tenantMode);
    $revision=static fn(int $id)=>(int)$pdo->query("SELECT tenant_status_revision FROM offers WHERE id=$id")->fetchColumn();

    // 1) draft -> sent: archive with tenant PDF output, revision + tenant audit, legacy parity.
    [$new,$old]=$both(['status'=>'sent']);
    repairAssert($new===$old && $new['archived']===true && $new['archive_error']==='','Sent result differs from delivered workflow');
    repairAssert($row(1)===$row(2),'Sent row differs from delivered workflow');
    repairAssert($pdfCalls===[[1,$w,1,'pdf.open']] && count($legacyArchive)===1,'Sent archive not triggered exactly once');
    $doc=$pdo->query('SELECT * FROM offer_documents')->fetchAll();
    repairAssert(count($doc)===1 && (int)$doc[0]['offer_id']===1 && $doc[0]['archive_event']==='sent' && $doc[0]['offer_status_snapshot']==='sent' && (int)$doc[0]['created_by']===1 && is_file($root.'/'.$doc[0]['file_path']),'Sent PDF archive record/file missing');
    $a=$pdo->query('SELECT tenant_id,offer_id,actor_id,old_status,new_status,revision FROM tenant_offer_status_audit')->fetchAll();
    repairAssert($a===[['tenant_id'=>$w,'offer_id'=>1,'actor_id'=>1,'old_status'=>'draft','new_status'=>'sent','revision'=>1]] && $revision(1)===1,'Tenant status audit/revision missing');
    repairAssert($audits[0][0]==='offer.status.changed' && $audits[0][2]==='1' && $audits[0][3]['tenant_id']===$w && $audits[0][3]['from']==='draft' && $audits[0][3]['to']==='sent' && $audits[0][3]['edit_locked']===true,'General status audit differs');
    // Repeated sent: no second archive.
    [$new,$old]=$both(['status'=>'sent']);
    repairAssert($new===$old && $new['archived']===false && count($pdfCalls)===1,'Repeated sent archived again');

    // 2) Unlock sent -> draft resets approval and removes only this offer's approvers.
    $pdo->exec("UPDATE offers SET approval_status='approved',approval_mode='any',approval_responsible_contact_id=11,approval_requested_by=1,approval_requested_at=NOW(),approval_decided_by=1,approval_decided_at=NOW(),approval_note='ok' WHERE id IN (1,2)");
    $pdo->exec("INSERT INTO offer_approvals(offer_id,contact_id,status) VALUES(1,11,'approved'),(2,11,'approved'),(3,11,'approved')");
    [$new,$old]=$both(['status'=>'draft']);
    repairAssert($new===$old && $new['approval_reset']===true,'Unlock result differs');
    repairAssert($row(1)===$row(2) && $row(1)['approval_status']==='not_requested' && $row(1)['approval_note']===null,'Approval reset differs');
    repairAssert(array_map('intval',$pdo->query('SELECT offer_id FROM offer_approvals ORDER BY offer_id')->fetchAll(PDO::FETCH_COLUMN))===[3],'Approvals of other offers removed or own kept');

    // 3) Rejection: reason required and active, note trimmed/limited, cleared on next change.
    $setEnv($tenantMode);
    $before=$state();
    repairAssert($service->update(1,$w,1,['status'=>'rejected'])['error']==='rejection_reason' && $service->update(1,$w,1,['status'=>'rejected','rejection_reason_id'=>'2'])['error']==='rejection_reason' && $before===$state(),'Missing/inactive rejection reason accepted');
    [$new,$old]=$both(['status'=>'rejected','rejection_reason_id'=>'1','rejection_note'=>'  Größe & Süd  ']);
    repairAssert($new===$old && $row(1)===$row(2) && $row(1)['rejection_reason_label']==='Preis zu hoch' && $row(1)['rejection_note']==='Größe & Süd' && (int)$row(1)['rejected']===1,'Rejection fields differ');
    [$new,$old]=$both(['status'=>'rejected','rejection_reason_id'=>'1','rejection_note'=>str_repeat('x',4100)]);
    repairAssert(mb_strlen((string)$row(1)['rejection_note'])===4000 && $row(1)===$row(2),'Rejection note limit differs');
    [$new,$old]=$both(['status'=>'created']);
    repairAssert($new===$old && $row(1)===$row(2) && $row(1)['rejection_reason_id']===null && (int)$row(1)['rejected']===0,'Rejection not cleared like delivered workflow');

    // 4) Unknown/inactive status.
    $before=$state();
    repairAssert($service->update(1,$w,1,['status'=>'unbekannt'])['error']==='invalid' && $before===$state(),'Unknown status accepted');
    $pdo->exec("UPDATE offer_statuses SET is_active=0 WHERE status_key='accepted'");
    repairAssert($service->update(1,$w,1,['status'=>'accepted'])['error']==='invalid' && $before===$state(),'Inactive status accepted');
    $pdo->exec("UPDATE offer_statuses SET is_active=1 WHERE status_key='accepted'");
    $reject(fn()=>$service->update(1,$w,1,['status'=>['sent']]),InvalidArgumentException::class);

    // 5) Tenant/object/action/live account boundaries.
    foreach([3,4,5,6] as $id)$reject(fn()=>$service->update(1,$w,$id,['status'=>'review']));
    $reject(fn()=>$service->update(1,$g,1,['status'=>'review']));
    $reject(fn()=>$service->update(1,$g,4,['status'=>'review']));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.status.change',0)");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");

    // 6) Sysadmin without membership/grant: full access; revoked role: denied.
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    repairAssert($service->update(3,$w,3,['status'=>'review'])['error']==='' && $pdo->query('SELECT status FROM offers WHERE id=3')->fetchColumn()==='review','Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$service->update(3,$w,3,['status'=>'draft']));$pdo->exec('DELETE FROM roles WHERE id=90');

    // 7) Archive failure keeps the committed status change and reports the error (delivered behaviour); no stray file/record.
    $pdfFail=true;$docs=(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn();
    $result=$service->update(1,$w,1,['status'=>'sent']);
    repairAssert($result['error']==='' && $result['archived']===true && $result['archive_error']!=='' && $pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Archive failure handling differs');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()===$docs,'Failed archive left a record');
    $pdfFail=false;
    $service->update(1,$w,1,['status'=>'draft']);

    // 8) Tenant audit failure rolls the status change back.
    $pdo->exec("CREATE TRIGGER status_audit_failure BEFORE INSERT ON tenant_offer_status_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $reject(fn()=>$service->update(1,$w,1,['status'=>'review']),PDOException::class);
    $pdo->exec('DROP TRIGGER status_audit_failure');

    // 9) Outside the released tenant offer mode the service refuses (legacy route stays responsible).
    $setEnv($legacyMode);$reject(fn()=>$service->update(1,$w,1,['status'=>'review']));$setEnv($tenantMode);
    repairAssert(!$pdo->inTransaction(),'Status service left transaction open');
    echo "Tenant offer full status: delivered-workflow parity (sent/archive, unlock/approval reset, rejection), catalog, tenant/object/action/live rights, Sysadmin, archive failure and audit rollback passed.\n";
} finally {
    foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
    $dbProperty->setValue(null,$oldDb);
    exec('rm -rf '.escapeshellarg($root));
}
