<?php
// Guarded synthetic workflow fixture; no memberships/grants/contact are added to the global Sysadmin.
$pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(3,90),(2,91)");
$sysCall=static function(string $action,string $note='Synthetic global decision')use($approval,$w):string {
    return $approval->execute(3,$w,1,$action,$approval->version(3,$w,1,$action),bin2hex(random_bytes(16)),['approval_note'=>$note]);
};
$round=static function(string $mode='all')use($reset,$call):void {
    $reset();$call(1,'request',['approver_contact_ids'=>[11,12],'approval_mode'=>$mode]);
};
$state=static function()use($pdo):array {
    return [$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_offer_workflow_audit ORDER BY id')->fetchAll()];
};
foreach(['all','any'] as $mode) {
    $round($mode);
    repairAssert($sysCall('approve')==='approved','Non-appointed Sysadmin did not finish '.$mode);
    repairAssert((int)$pdo->query('SELECT approval_decided_by FROM offers WHERE id=1')->fetchColumn()===3,'Wrong actual actor');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_approvals WHERE offer_id=1 AND status='not_required' AND decided_by_user_id IS NULL")->fetchColumn()===2,'Fabricated reviewer consent');
    $audit=$pdo->query("SELECT * FROM tenant_offer_workflow_audit WHERE action_code='approval.approve' ORDER BY id DESC LIMIT 1")->fetch();
    repairAssert((int)$audit['actor_id']===3 && json_decode($audit['after_values'],true)['decision_authority']==='global_sysadmin','Override authority not audited');
}
$round('any');repairAssert($sysCall('reject')==='rejected','Sysadmin rejection did not finish any mode');
$round();$expected=$approval->version(3,$w,1,'approve');
foreach(['locked','revoked','superadmin'] as $case) {
    if($case==='locked')$pdo->exec("UPDATE users SET status='locked' WHERE id=3");
    if($case==='revoked')$pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    if($case==='superadmin')$pdo->exec('UPDATE user_roles SET role_id=91 WHERE user_id=3');
    $before=$state();
    $fails(fn()=>$approval->execute(3,$w,1,'approve',$expected,bin2hex(random_bytes(16)),[]));
    repairAssert($before===$state(),'Denied '.$case.' modified approval');
    $pdo->exec("UPDATE users SET status='active' WHERE id=3; DELETE FROM user_roles WHERE user_id=3; INSERT INTO user_roles VALUES(3,90)");
}
// An ordinary Superadmin with normal object/action rights remains an assigned reviewer.
$reset();$call(1,'request',['approver_contact_ids'=>[11],'approval_mode'=>'all']);
$fails(fn()=>$call(2,'approve'));
$round('all');repairAssert($call(2,'approve')==='partial','Superadmin gained global override');
repairAssert($call(1,'approve')==='approved','Regular all rule changed');
// A Sysadmin who is also appointed records only their own actual decision.
$pdo->exec('UPDATE users SET wenzel_contact_id=12 WHERE id=3');
$round('all');repairAssert($sysCall('approve')==='approved','Appointed Sysadmin did not finish');
repairAssert((int)$pdo->query("SELECT decided_by_user_id FROM offer_approvals WHERE offer_id=1 AND approver_contact_id=12")->fetchColumn()===3,'Own decision missing');
$pdo->exec('UPDATE users SET wenzel_contact_id=NULL WHERE id=3');
// Shared Sysadmin authority also overrides personal denials without adding a new grant.
$pdo->exec('INSERT INTO user_roles VALUES(1,90)');
$round();$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.approve',0)");
repairAssert($call(1,'approve')==='approved','Personal denial restricted global Sysadmin');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND action_code='action.offers.approval.approve'; DELETE FROM user_roles WHERE user_id=1 AND role_id=90");
$round();
foreach(['workspace','policy'] as $gate) {
    $sql=$gate==='workspace'?"UPDATE tenant_workspace_releases SET is_ready=%d WHERE tenant_id=$w":"UPDATE tenant_action_policies SET is_enabled=%d WHERE tenant_id=$w AND scope_code='offers'";
    $pdo->exec(sprintf($sql,0));$before=$state();$fails(fn()=>$sysCall('approve'));repairAssert($before===$state(),'Gate denial wrote data');$pdo->exec(sprintf($sql,1));
}
$fails(fn()=>$approval->version(3,$w,4,'approve'));
$fails(fn()=>$approval->version(3,$w,6,'approve'));
$stale=$approval->version(3,$w,1,'approve');$pdo->exec("UPDATE offers SET title='Changed after Sysadmin form' WHERE id=1");
$conflict(fn()=>$approval->execute(3,$w,1,'approve',$stale,bin2hex(random_bytes(16)),[]));
$before=$state();
$pdo->exec("CREATE TRIGGER sysadmin_audit_failure BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic sysadmin audit failure'");
try{$sysCall('approve');throw new RuntimeException('Audit failure swallowed');}catch(PDOException){}
repairAssert($before===$state(),'Failed audit committed Sysadmin decision');$pdo->exec('DROP TRIGGER sysadmin_audit_failure');
repairAssert($sysCall('approve')==='approved','Decision after rollback failed');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=3')->fetchColumn()===0,'Helper membership created');
$pdo->exec('DELETE FROM user_roles WHERE role_id IN (90,91)');
echo "Sysadmin decisions: non-member all/any override, rejection, actual actor/audit, no invented consent, personal denial, Superadmin exclusion, lock/revocation, gates, stale input and atomic rollback passed.\n";
