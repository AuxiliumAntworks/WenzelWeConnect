<?php
// Runs inside the ownership/socket-guarded synthetic database suite.
$selected=$linkReader->selectedPortal(1,$w,$chosen);
repairAssert($selected===['name'=>'Tenant Portal','url'=>'https://portal.example.invalid/login'],'Assigned portal label/URL missing or extra data exposed');
$blocked(fn()=>$linkReader->selectedPortal(1,$g,$chosen),'Foreign tenant portal label leaked');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
repairAssert($linkReader->selectedPortal(1,$w,$chosen)===$selected,'Reader cannot see assigned portal');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=0 WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$blocked(fn()=>$linkReader->selectedPortal(1,$w,$chosen),'Denied reader sees portal');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($linkReader->selectedPortal(99,$w,$chosen)===$selected,'Sysadmin without membership cannot see assigned portal');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$linkReader->selectedPortal(99,$w,$chosen),'Locked sysadmin sees portal');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$linkReader->selectedPortal(99,$w,$chosen),'Revoked sysadmin sees portal');
$pdo->exec("UPDATE tender_portals SET customer_id=2 WHERE id=$pid");
repairAssert($linkReader->selectedPortal(1,$w,$chosen)===null,'Cross-company portal label leaked');
$pdo->exec("UPDATE tender_portals SET customer_id=1,tenant_id=$g WHERE id=$pid");
repairAssert($linkReader->selectedPortal(1,$w,$chosen)===null,'Cross-tenant portal label leaked through corrupt relation');
$pdo->exec("UPDATE tender_portals SET tenant_id=$w WHERE id=$pid");
echo "Selected portal: customer/tenant isolation, reader, deny, global sysadmin, locked account and role revocation passed.\n";
