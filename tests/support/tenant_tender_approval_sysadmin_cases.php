<?php
// Reuse the non-member account from the batch-upload regression, with no helper grants.
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
$candidateIds=static fn(): array=>array_map('intval',array_column($approval->people(1,$w,$rt),'id'));
repairAssert($approval->decisionAllowed(99,$w,$rt),'Active global sysadmin cannot approve');
repairAssert(in_array(99,$candidateIds(),true),'Global sysadmin without membership missing from approver candidates');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders.approval',0)");
repairAssert(!in_array(2,$candidateIds(),true),'Ordinary member denial ignored in candidates');
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(2,99)");
repairAssert(in_array(2,$candidateIds(),true),'Personal denial hid global sysadmin approver');
$pdo->exec("DELETE FROM user_roles WHERE user_id=2 AND role_id=99");
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND scope_code='tenders.approval'");

$sysTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$docs->store(1,$w,$sysTender,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$sysTender)),bin2hex(random_bytes(16)),'sysadmin-approval.txt','final','Synthetic sysadmin approval');
$sysExpected=$approval->version(1,$w,$sysTender);
foreach(['locked','revoked','superadmin'] as $sysState){
 if($sysState==='locked')$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
 elseif($sysState==='revoked')$pdo->exec("DELETE FROM user_roles WHERE user_id=99");
 else $pdo->exec("UPDATE roles SET code='superadmin',name='Superadmin' WHERE id=99");
 repairAssert(!in_array(99,$candidateIds(),true),$sysState.' sysadmin still selectable');
 repairAssert(!$approval->decisionAllowed(99,$w,$rt),$sysState.' sysadmin still authorized');
 $blocked(fn()=>$approval->request(1,$w,$sysTender,$sysExpected,bin2hex(random_bytes(16)),'any',[99]),$sysState.' sysadmin selected in direct request');
 repairAssert($approval->current(1,$w,$sysTender)===null,'Denied request created partial approval');
 if($sysState==='locked')$pdo->exec("UPDATE users SET status='active' WHERE id=99");
 elseif($sysState==='revoked')$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
 else $pdo->exec("UPDATE roles SET code='sysadmin',name='Sysadmin' WHERE id=99");
}
$sysRound=$approval->request(1,$w,$sysTender,$sysExpected,bin2hex(random_bytes(16)),'all',[1,99]);
repairAssert($approval->decide(1,$w,$sysTender,$sysRound,$approval->version(1,$w,$sysTender),bin2hex(random_bytes(16)),'approved','Synthetic first approval')==='pending','All-of-two approved too early');
$sysExpected=$approval->version(1,$w,$sysTender);
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$approval->decide(99,$w,$sysTender,$sysRound,$sysExpected,bin2hex(random_bytes(16)),'approved','Synthetic'), 'Locked sysadmin could decide');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$approval->decide(99,$w,$sysTender,$sysRound,$sysExpected,bin2hex(random_bytes(16)),'approved','Synthetic'), 'Revoked sysadmin could decide');
repairAssert($approval->current(1,$w,$sysTender)['status']==='pending','Denied decision completed round');
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
repairAssert($approval->decide(99,$w,$sysTender,$sysRound,$sysExpected,bin2hex(random_bytes(16)),'approved','Synthetic global sysadmin approval')==='approved','Non-member sysadmin could not complete all-of-two');
$pdo->exec("DELETE FROM user_roles WHERE user_id=99");
repairAssert(count($candidateIds())===2,'Ordinary approver candidates changed');
echo "Tender approval sysadmin: non-member selection, personal denial, ordinary roles, account lock, role revocation, superadmin exclusion and all-of-two decisions passed.\n";
