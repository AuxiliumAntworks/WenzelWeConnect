<?php
// Included by the guarded, disposable MariaDB workflow fixture.
$pdo->exec('ALTER TABLE users ADD wenzel_contact_id INT NULL');
$pdo->exec("UPDATE users SET wenzel_contact_id=CASE id WHEN 1 THEN 11 WHEN 2 THEN 12 END");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,12)");
$pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1),(2,$w,2)");
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,1,2)");
$pdo->exec("ALTER TABLE offers ADD approval_mode VARCHAR(10), ADD approval_responsible_contact_id INT, ADD approval_requested_by INT, ADD approval_requested_at DATETIME, ADD approval_decided_by INT, ADD approval_decided_at DATETIME, ADD approval_note TEXT");
$pdo->exec("CREATE TABLE offer_approvals(id INT PRIMARY KEY AUTO_INCREMENT,offer_id INT UNSIGNED NOT NULL,approver_contact_id INT,status VARCHAR(30),decided_by_user_id INT NULL,comment TEXT,decided_at DATETIME,created_at DATETIME,updated_at DATETIME,UNIQUE(offer_id,approver_contact_id),FOREIGN KEY(offer_id) REFERENCES offers(id)) ENGINE=InnoDB");
$pdo->exec("UPDATE offers SET sent_at=NULL,status='review',approval_status='not_requested' WHERE id=1");
$approval = new App\Tenancy\TenantOfferApproval($pdo);
$call = static function(int $actor,string $action,array $input=[]) use($approval,$w):string {
    return $approval->execute($actor,$w,1,$action,$approval->version($actor,$w,1,$action),bin2hex(random_bytes(16)),$input);
};
$conflict = static function(callable $fn):void {
    try{$fn();}catch(App\Tenancy\PermissionConflict){return;}
    throw new RuntimeException('Expected approval conflict');
};
// Selection includes all active tenant contacts. Decision authority remains independent.
$fails(fn()=>$approval->version(1,$w,4,'request'));
$pdo->exec('UPDATE users SET wenzel_contact_id=NULL WHERE id=2');
repairAssert($call(1,'request',['approver_contact_ids'=>[12]])==='requested','Contact without a linked user was excluded');
$fails(fn()=>$call(2,'approve'));
$pdo->exec("UPDATE offers SET status='review',approval_status='not_requested' WHERE id=1; DELETE FROM offer_approvals WHERE offer_id=1");
$pdo->exec('UPDATE users SET wenzel_contact_id=12 WHERE id=2');
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=12");
$fails(fn()=>$call(1,'request',['approver_contact_ids'=>[12]]));
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,12)");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.approval.approve',0)");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.approval.reject',0)");
repairAssert($call(1,'request',['approver_contact_ids'=>[12]])==='requested','Contact was excluded by recipient decision rights');
$fails(fn()=>$call(2,'approve'));$fails(fn()=>$call(2,'reject'));
$pdo->exec("UPDATE offers SET status='review',approval_status='not_requested' WHERE id=1; DELETE FROM offer_approvals WHERE offer_id=1");
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=2 AND action_code='action.offers.approval.approve'");
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=2 AND action_code='action.offers.approval.reject'");
// A mailbox/contact with no account at all remains selectable; no user or grant is invented.
$pdo->exec("INSERT INTO wenzel_contacts(id,is_active) VALUES(13,1); INSERT INTO tenant_internal_contacts VALUES($w,13)");
repairAssert($call(1,'request',['approver_contact_ids'=>[13,13],'approval_mode'=>'any'])==='requested','Mailbox without account was excluded');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=1')->fetchColumn()===1,'Duplicate contact was not deduplicated');
$fails(fn()=>$call(2,'approve'));
$pdo->exec("UPDATE offers SET status='review',approval_status='not_requested' WHERE id=1; DELETE FROM offer_approvals WHERE offer_id=1");
foreach(['locked','disabled'] as $status){
    $pdo->prepare('UPDATE users SET status=? WHERE id=2')->execute([$status]);
    repairAssert($call(1,'request',['approver_contact_ids'=>[12]])==='requested','Account status filtered contact selection');
    $fails(fn()=>$call(2,'approve'));
    $pdo->exec("UPDATE offers SET status='review',approval_status='not_requested' WHERE id=1; DELETE FROM offer_approvals WHERE offer_id=1");
}
$pdo->exec("UPDATE users SET status='active' WHERE id=2; UPDATE wenzel_contacts SET is_active=0 WHERE id=13");
$fails(fn()=>$call(1,'request',['approver_contact_ids'=>[13]]));
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=13; DELETE FROM wenzel_contacts WHERE id=13");
// Audit failure must roll back root state and the whole approval round.
$pdo->exec("CREATE TRIGGER fail_approval_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$call(1,'request',['approver_contact_ids'=>[11,12]]);throw new RuntimeException('Audit failure not surfaced');}catch(PDOException){}
repairAssert($pdo->query('SELECT COUNT(*) FROM offer_approvals')->fetchColumn()==0,'Audit failure leaked approval rows');
repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='review','Audit failure changed root');
$pdo->exec('DROP TRIGGER fail_approval_audit');
repairAssert($call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>'all'])==='requested','Request failed');
$stale=$approval->version(2,$w,1,'approve');
repairAssert($call(1,'approve')==='partial','All mode finalized too early');
$conflict(fn()=>$approval->execute(2,$w,1,'approve',$stale,bin2hex(random_bytes(16)),[]));
$fails(fn()=>$call(1,'approve'));
// Revocation after request is checked at decision time.
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w");
$fails(fn()=>$call(2,'approve'));
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.approval.approve',0)");
$fails(fn()=>$call(2,'approve'));
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=2 AND action_code='action.offers.approval.approve'");
repairAssert($call(2,'approve')==='approved','All mode did not finalize');
repairAssert($call(1,'request',['approver_contact_ids'=>[11]])==='requested','Approved offer cannot be requested again');
// Independent synthetic rounds; content-edit locks remain separate from re-requesting approval.
$reset=static function() use($pdo):void{$pdo->exec("UPDATE offers SET status='review',approval_status='rejected' WHERE id=1");};
$reset();
$call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>'any']);
repairAssert($call(1,'reject')==='partial','Any mode rejected too early');
repairAssert($call(2,'approve')==='approved','Any mode approval failed');
$reset();
$call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>'any']);
repairAssert($call(1,'approve')==='approved','Any mode must accept first approval');
repairAssert($pdo->query("SELECT status FROM offer_approvals WHERE approver_contact_id=12")->fetchColumn()==='not_required','Remaining decision not closed');
$reset();
$call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>'any']);
$call(1,'reject');
repairAssert($call(2,'reject')==='rejected','Any mode must reject when all reject');
$reset();
$call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>'all']);
repairAssert($call(1,'reject')==='rejected','All mode must reject first rejection');
$reset();
$request=bin2hex(random_bytes(16));
$approval->execute(1,$w,1,'request',$approval->version(1,$w,1,'request'),$request,['approver_contact_ids'=>[11]]);
$fails(fn()=>$call(2,'approve')); // User 2 has rights, but is not appointed in this round.
$conflict(fn()=>$approval->execute(1,$w,1,'approve',$approval->version(1,$w,1,'approve'),$request,[]));
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=11");
$fails(fn()=>$call(1,'approve'));
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,11)");
repairAssert($call(1,'approve')==='approved','Decision after restored mapping failed');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code LIKE 'approval.%'")->fetchColumn()>10,'Missing approval audit history');
echo "Approval persistence: tenant/contact/actor/action boundaries, all/any decisions, stale/replayed commands, revocations and atomic audit rollback passed.\n";
