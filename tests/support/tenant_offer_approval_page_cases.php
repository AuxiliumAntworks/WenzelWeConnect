<?php
// Included by the isolated approval-read integration test; all records are synthetic.
$pdo->exec('ALTER TABLE users ADD wenzel_contact_id INT NULL');
$pageService = new App\Tenancy\TenantOfferApprovalPageData($pdo);
$pageRead = static function(int $actor=1, int $offer=1) use ($pageService,$pdo,$w): array {
    $pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
    try { return $pageService->data($actor,$w,$offer,'workspace-test','test-secret'); }
    finally { $pdo->rollBack(); }
};
$pageService->data(1,$w,1,'workspace-test','test-secret');
repairAssert(!$pdo->inTransaction(),'Page left owned transaction open');
$deny(fn()=>$pageService->data(1,$w,999,'workspace-test','test-secret'),'owned transaction wrong offer');
repairAssert(!$pdo->inTransaction(),'Page left failed transaction open');
$result=$read();
$page = $pageRead();
repairAssert(!$page['currentUserCanDecide'] && !$page['canRequestApproval'] && $page['approvalForms']===[], 'Read rights minted write forms');
repairAssert($page['approvalCounts']===$result['approvalCounts'] && $page['logs']===$result['logs'] && $page['mailLogs']===$result['mailLogs'], 'View mapping lost history');
repairAssert($page['selectedApproverIds']===[10,20] && $page['fmtDateTime']('2026-09-10 12:30:00')==='10.09.2026 12:30', 'View mapping changed selection/date');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.approval.request',1),($w,1,'offers','action.offers.approval.approve',1),($w,1,'offers','action.offers.approval.reject',1),($w,1,'offers','action.offers.pdf.open',1)");
$page=$pageRead();
repairAssert(!$page['currentUserCanDecide'] && array_keys($page['approvalForms'])===['approval.request'], 'Unassigned user got decision controls');
$pdo->exec("INSERT INTO roles(id,code,name) VALUES(88,'superadmin','Superadmin'); INSERT INTO user_roles(user_id,role_id) VALUES(1,88)");
$page=$pageRead();repairAssert(!$page['currentUserIsSysadmin'] && !$page['currentUserCanDecide'],'Superadmin inherited global Sysadmin decision');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=88');$pdo->exec('DELETE FROM roles WHERE id=88');
$pdo->exec('UPDATE users SET wenzel_contact_id=20 WHERE id=1');
$page=$pageRead();
repairAssert($page['canApprove'] && $page['canReject'] && $page['currentApproval']['id']===1, 'Assigned actor lacks controls');
// Existing email identities must drive the very same controls as an explicit link.
$identityUser=$pdo->query('SELECT email,username,wenzel_contact_id FROM users WHERE id=1')->fetch();
$pdo->exec("UPDATE users SET wenzel_contact_id=NULL,email='  ZORA@EXAMPLE.INVALID  ',username=NULL WHERE id=1");
repairAssert($pageRead()['canApprove'] && $pageRead()['currentApproval']['id']===1,'Email identity missing from page');
$pdo->exec("UPDATE users SET email='not-an-email',username=' Zora@Example.Invalid ' WHERE id=1");
repairAssert($pageRead()['canReject'],'Email-shaped username missing from page');
$pdo->exec("UPDATE users SET username='zora+alias@example.invalid' WHERE id=1");
repairAssert(!$pageRead()['currentUserCanDecide'],'Unrecorded email alias received controls');
$pdo->exec("UPDATE users SET username='anna@example.invalid' WHERE id=1");
repairAssert(!$pageRead()['currentUserCanDecide'],'Already-decided contact received controls');
$pdo->prepare('UPDATE users SET email=?,username=?,wenzel_contact_id=? WHERE id=1')->execute(array_values($identityUser));
$requests=[];
foreach($page['approvalForms'] as $action=>$signed) {
    $context=App\Tenancy\PermissionFormContext::verify($signed['context'],$signed['signature'],'test-secret',1);
    repairAssert($context['actor']===1 && $context['tenant']===$w && $context['subject']===1 && $context['workspace']==='workspace-test' && $context['action']===$action && $context['type']==='offer_operation', 'Wrong signed context');
    repairAssert($context['expected']===(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1),'Wrong content binding');
    $requests[]=$context['request'];
}
repairAssert(count(array_unique($requests))===3, 'Actions share replay key');
foreach($page['approvalUrls'] as $url) {parse_str((string)parse_url($url,PHP_URL_QUERY),$query);repairAssert($query===['id'=>'1','tenant'=>(string)$w],'Tenant lost in view URL');}
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.approve',0)");
$page=$pageRead();repairAssert(!$page['canApprove'] && $page['canReject'] && !isset($page['approvalForms']['approval.approve']),'Approve denial not reflected');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.approval.approve'");
$pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=20');
repairAssert(!$pageRead()['currentUserCanDecide'],'Inactive reviewer retained decision controls');
$pdo->exec('UPDATE wenzel_contacts SET is_active=1 WHERE id=20');
$pdo->exec("INSERT INTO roles(id,code,name) VALUES(89,'sysadmin','Sysadmin'); INSERT INTO user_roles(user_id,role_id) VALUES(3,89)");
$page=$pageRead(3);repairAssert($page['currentUserIsSysadmin'] && !$page['currentUserIsSuperadmin'] && $page['currentApproval']===null && $page['canApprove'] && $page['canReject'],'Global Sysadmin requires membership or assignment');
$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'disabled')");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(3,$w,'offers','action.offers.approval.approve',0)");
repairAssert($pageRead(3)['canApprove'],'Personal deny restricted global Sysadmin');
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny(fn()=>$pageRead(3),'page locked Sysadmin');
$pdo->exec("UPDATE users SET status='active' WHERE id=3");
$pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=89');$deny(fn()=>$pageRead(3),'page global role revoked');
$pdo->exec('DELETE FROM roles WHERE id=89');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=3 AND tenant_id=$w");
$pdo->exec("DELETE FROM user_tenant_memberships WHERE user_id=3 AND tenant_id=$w");
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w AND role_id=1");
$page=$pageRead(1,3);repairAssert($page['approvalForms']===[] && !$page['canRequestApproval'],'All-read grants write on someone else\'s offer');
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='own' WHERE tenant_id=$w AND role_id=1");
$pdo->exec("DELETE FROM tenant_role_action_permissions WHERE tenant_id=$w AND action_code IN ('action.offers.approval.request','action.offers.approval.approve','action.offers.approval.reject','action.offers.pdf.open')");
echo "PASS: existing-view data, live per-action controls, signed tenant/workspace/content context, Sysadmin without assignment, revocation and read-only page.\n";
