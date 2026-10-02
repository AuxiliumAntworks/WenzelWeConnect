<?php
// Included in the guarded synthetic MariaDB suite only.
$specific = new App\Tenancy\TenantTenderSubmissionPortal($pdo);
$specificInput = ['tender_link'=>'https://portal.example.invalid/tender/specific','portal_username'=>'secret-user','portal_password'=>'specific-password'];
$pdo->exec("UPDATE tenders SET status_code='approval' WHERE id=$chosen");
$beforeTender = $service->find(1,$w,$chosen);
$oldPortal = $portal->find($pdo,$pid);
$expected = $specific->version(1,$w,$chosen);
$request = bin2hex(random_bytes(16));
$specificId = $specific->save(1,$w,$chosen,$expected,$request,$specificInput);
$saved = $portal->find($pdo,$specificId);
repairAssert($specificId!==$pid && (int)$saved['customer_id']===1 && (int)$saved['tenant_id']===$w && $saved['url']===$specificInput['tender_link'],'Specific portal not listed with exact link and customer');
repairAssert(App\Services\TenderCredentialService::portalPasswordDecrypt($saved['password_encrypted'],$pdo)==='specific-password','Specific password not encrypted/reloadable');
repairAssert($portal->find($pdo,$pid)===$oldPortal,'Shared selected portal was overwritten');
repairAssert($service->find(1,$w,$chosen)===$beforeTender,'Portal save changed approved content/status/version');
repairAssert($linkReader->read(1,$w,$chosen)['portal_id']===$specificId,'Specific portal not assigned to tender');
repairAssert($specific->save(1,$w,$chosen,$expected,$request,$specificInput)===$specificId,'Replay duplicated portal');
$blocked(fn()=>$specific->save(1,$w,$chosen,$expected,$request,array_replace($specificInput,['portal_username'=>'changed'])),'Changed replay accepted');
$blocked(fn()=>$specific->save(1,$w,$chosen,$expected,bin2hex(random_bytes(16)),$specificInput),'Stale form accepted');
$blankPassword=array_replace($specificInput,['portal_password'=>'']);
repairAssert($specific->save(1,$w,$chosen,$specific->version(1,$w,$chosen),bin2hex(random_bytes(16)),$blankPassword)===$specificId,'Blank password lost existing password or duplicated exact portal');
$count=(int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn();
foreach(['javascript:alert(1)','https://user:password@example.invalid',''] as $invalid){
 $blocked(fn()=>$specific->save(1,$w,$chosen,$specific->version(1,$w,$chosen),bin2hex(random_bytes(16)),array_replace($specificInput,['tender_link'=>$invalid])),'Invalid URL accepted');
}
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn()===$count,'Invalid save left partial portal');
$blocked(fn()=>$specific->save(1,$g,$chosen,$expected,bin2hex(random_bytes(16)),$specificInput),'Foreign tenant write');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$specific->save(1,$w,$chosen,$expected,bin2hex(random_bytes(16)),$specificInput),'Reader write');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$sysExpected=$specific->version(99,$w,$chosen);
repairAssert($specific->save(99,$w,$chosen,$sysExpected,bin2hex(random_bytes(16)),$specificInput)===$specificId,'Sysadmin without membership cannot save');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$specific->save(99,$w,$chosen,$sysExpected,bin2hex(random_bytes(16)),$specificInput),'Locked sysadmin write');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$specific->save(99,$w,$chosen,$sysExpected,bin2hex(random_bytes(16)),$specificInput),'Revoked sysadmin write');
$otherId=$specific->save(1,$w,$chosen,$specific->version(1,$w,$chosen),bin2hex(random_bytes(16)),array_replace($blankPassword,['tender_link'=>'https://other.example.invalid/tender']));
repairAssert(empty($portal->find($pdo,$otherId)['password_encrypted']),'Password silently copied to another portal');
repairAssert(!str_contains((string)$pdo->query('SELECT GROUP_CONCAT(payload_hash) FROM tenant_tender_portal_writes')->fetchColumn(),'specific-password'),'Password leaked into replay log');
// A failed link update must also roll back the newly inserted portal.
$portalCount=(int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn();
$priorLink=$linkReader->read(1,$w,$chosen);
$pdo->exec("CREATE TRIGGER specific_portal_rollback BEFORE INSERT ON tenant_tender_portal_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic link failure'");
try {
 try {$specific->save(1,$w,$chosen,$specific->version(1,$w,$chosen),bin2hex(random_bytes(16)),array_replace($specificInput,['tender_link'=>'https://rollback.example.invalid']));throw new RuntimeException('Expected rollback');}
 catch(PDOException $error) {repairAssert(str_contains($error->getMessage(),'synthetic link failure'),'Unexpected failure');}
} finally {$pdo->exec('DROP TRIGGER specific_portal_rollback');}
repairAssert($linkReader->read(1,$w,$chosen)===$priorLink && (int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn()===$portalCount,'Failed link write was not atomic');
$pdo->exec("UPDATE tenders SET status_code='draft' WHERE id=$chosen");
// Restore the pre-existing fixture association for subsequent cases.
$pdo->beginTransaction();
$linkReader->save(1,$w,$chosen,$linkReader->read(1,$w,$chosen)['expected'],['portal_id'=>(string)$pid,'tender_link'=>'']);
$pdo->commit();
echo "Specific portal: exact URL/customer/tenant, encrypted password, unchanged shared portal and approval state, replay, stale/invalid input, reader, sysadmin/revocation passed.\n";
