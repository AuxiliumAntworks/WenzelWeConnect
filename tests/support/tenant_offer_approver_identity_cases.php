<?php
// Runs inside the guarded synthetic workflow database with captured mail only.
(function() use ($pdo, $w, $g, $flow, $fails, $notificationTransport): void {
    $users=$pdo->query('SELECT id,email,username,wenzel_contact_id FROM users WHERE id IN (1,2,3) ORDER BY id')->fetchAll();
    $contacts=$pdo->query('SELECT id,name,email,is_active FROM wenzel_contacts WHERE id IN (11,12) ORDER BY id')->fetchAll();
    $pageService=new App\Tenancy\TenantOfferApprovalPageData($pdo);
    $page=static fn(int $actor=1):array=>$pageService->data($actor,$w,1,'identity-workspace','identity-secret');
    $submit=static function(array $data,string $action,int $actor=1,array $input=[]) use($flow,$w):string {
        $signed=$data['approvalForms']['approval.'.$action];
        $context=App\Tenancy\PermissionFormContext::verify($signed['context'],$signed['signature'],'identity-secret',$actor);
        return $flow->execute($actor,$w,1,$action,$context['expected'],$context['request'],$input);
    };
    $assertUntouched=static function(callable $operation) use($pdo,$fails,$notificationTransport):void {
        $before=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll();
        $audit=(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn();
        $mail=count($notificationTransport->messages);
        $fails($operation);
        repairAssert($before===$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll(),'Denied identity changed votes');
        repairAssert($audit===(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn() && $mail===count($notificationTransport->messages),'Denied identity left audit or notification');
    };
    try {
        $pdo->exec("UPDATE users SET wenzel_contact_id=NULL,email='  REVIEWER@EXAMPLE.INVALID  ',username='not-an-email' WHERE id=1");
        $pdo->exec("UPDATE wenzel_contacts SET email='reviewer@example.invalid',name=CASE id WHEN 11 THEN 'Z last name' ELSE 'A first name' END WHERE id IN (11,12)");
        repairAssert($submit($page(),'request',1,['approver_contact_ids'=>[11,12],'approval_mode'=>'all'])==='requested','Identity test request failed');
        $data=$page();
        $first=(int)$pdo->query("SELECT MIN(id) FROM offer_approvals WHERE offer_id=1 AND status='pending'")->fetchColumn();
        repairAssert($data['canApprove'] && (int)$data['currentApproval']['id']===$first && (int)$data['currentApproval']['approver_contact_id']===11,'Page did not choose first pending id independent of name sorting');
        // Compare the preserved matching contract with the actual legacy service.
        $user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
        $legacyIds=App\Services\OfferApprovalDataService::userContactIds($pdo,$user);sort($legacyIds);
        repairAssert($legacyIds===[11,12],'Fixture does not exercise legacy shared mailbox identity');
        $pdo->exec("UPDATE users SET email='other@example.invalid' WHERE id=1");
        $assertUntouched(fn()=>$submit($data,'approve'));
        repairAssert(!$page()['canApprove'],'Removed email kept page controls');
        $pdo->exec("UPDATE users SET email='invalid',username=' Reviewer@Example.Invalid ' WHERE id=1");
        $data=$page();repairAssert($data['canApprove'],'Username identity lost');
        $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
        $assertUntouched(fn()=>$submit($data,'approve'));
        $pdo->exec("UPDATE users SET status='active' WHERE id=1");
        $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
        $assertUntouched(fn()=>$submit($data,'approve'));
        $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
        $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.approve',0)");
        repairAssert(!$page()['canApprove'] && $page()['canReject'],'Identity granted a denied action');
        $assertUntouched(fn()=>$submit($data,'approve'));
        $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.approval.approve'");
        $pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id IN (11,12)');
        repairAssert(!$page()['currentUserCanDecide'],'Inactive email reviewers allowed');
        $assertUntouched(fn()=>$submit($data,'approve'));
        $pdo->exec('UPDATE wenzel_contacts SET is_active=1 WHERE id IN (11,12)');
        $pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id IN (11,12)");
        $pdo->exec("INSERT IGNORE INTO tenant_internal_contacts VALUES($g,11),($g,12)");
        repairAssert(!$page()['currentUserCanDecide'],'Foreign email reviewers allowed');
        $assertUntouched(fn()=>$submit($data,'approve'));
        $pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$g AND contact_id IN (11,12)");
        $pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,11),($w,12)");
        // Exact address semantics; no plus-alias, local-part or display-name matching.
        foreach(['reviewer+alias@example.invalid','reviewer','Reviewer <reviewer@example.invalid>'] as $invalid){
            $pdo->prepare('UPDATE users SET username=? WHERE id=1')->execute([$invalid]);
            repairAssert(!$page()['currentUserCanDecide'],'Invalid/alias identity granted control');
            $assertUntouched(fn()=>$submit($data,'approve'));
        }
        $pdo->exec("UPDATE users SET username='Reviewer@Example.Invalid' WHERE id=1");
        repairAssert($submit($page(),'approve')==='partial','Email decision finalized all mode too soon');
        $rows=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll();
        repairAssert($rows[0]['status']==='approved' && (int)$rows[0]['decided_by_user_id']===1 && $rows[1]['status']==='pending','Email vote changed wrong or multiple rows');
        $next=$page();repairAssert((int)$next['currentApproval']['approver_contact_id']===12,'Page failed to advance to next existing pending reviewer');
        repairAssert($submit($next,'approve')==='approved','Second matching reviewer did not finish all mode');
        repairAssert(!$page()['currentUserCanDecide'],'Completed identity retained controls');
        $audit=$pdo->query("SELECT actor_id,after_values FROM tenant_offer_workflow_audit WHERE action_code='approval.approve' ORDER BY id DESC LIMIT 1")->fetch();
        repairAssert((int)$audit['actor_id']===1 && json_decode($audit['after_values'],true)['decision_authority']==='assigned_approver','Email decision lost actual actor/authority');
        repairAssert($pdo->query('SELECT wenzel_contact_id FROM users WHERE id=1')->fetchColumn()===null,'Identity lookup created persistent user/contact binding');
        repairAssert($submit($page(),'request',1,['approver_contact_ids'=>[11,12],'approval_mode'=>'any'])==='requested','Any identity request failed');
        repairAssert($submit($page(),'reject')==='partial' && $submit($page(),'reject')==='rejected','Username rejection changed any mode');
        // A matching address does not turn an unassigned Sysadmin override into a vote for another reviewer.
        $pdo->exec("INSERT INTO roles(id,code,name) VALUES(95,'sysadmin','Identity test Sysadmin'); INSERT INTO user_roles VALUES(3,95)");
        $pdo->exec("UPDATE users SET wenzel_contact_id=NULL,email='reviewer@example.invalid',username=NULL WHERE id=3");
        repairAssert($submit($page(),'request',1,['approver_contact_ids'=>[11,12],'approval_mode'=>'all'])==='requested','Override identity request failed');
        $global=$page(3);repairAssert($global['canReject'] && $global['currentApproval']===null,'Sysadmin claimed email-matched reviewer row');
        repairAssert($submit($global,'reject',3)==='rejected','Sysadmin override lost');
        repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_approvals WHERE offer_id=1 AND (status<>'not_required' OR decided_by_user_id IS NOT NULL)")->fetchColumn()===0,'Sysadmin fabricated email reviewer votes');
        echo "PASS: shared email/username identity, exact addresses, lowest pending row, page-to-signed-workflow, all/any, live revocation, no cross-tenant or action grants, actual actor and Sysadmin override.\n";
    } finally {
        $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=95; DELETE FROM roles WHERE id=95');
        foreach($users as $u)$pdo->prepare('UPDATE users SET email=?,username=?,wenzel_contact_id=? WHERE id=?')->execute([$u['email'],$u['username'],$u['wenzel_contact_id'],$u['id']]);
        foreach($contacts as $c)$pdo->prepare('UPDATE wenzel_contacts SET name=?,email=?,is_active=? WHERE id=?')->execute([$c['name'],$c['email'],$c['is_active'],$c['id']]);
    }
})();
