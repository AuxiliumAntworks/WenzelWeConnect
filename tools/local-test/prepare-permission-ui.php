<?php
declare(strict_types=1);
// The included installer verifies the isolated instance and synthetic web database.
require __DIR__.'/prepare-tenant-foundation.php';
$pdo->beginTransaction();
try {
    $w=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) SELECT $w,'offers',1 WHERE NOT EXISTS (SELECT 1 FROM tenant_permission_scopes WHERE tenant_id=$w AND scope_code='offers')");
    $pdo->exec("INSERT INTO tenant_permission_administrators SELECT 1,$w,'offers',3 WHERE NOT EXISTS (SELECT 1 FROM tenant_permission_administrators WHERE user_id=1 AND tenant_id=$w AND scope_code='offers')");
    $user=$pdo->query("SELECT id FROM users WHERE username='local-rights-subject'")->fetchColumn();
    if (!$user) {
        $s=$pdo->prepare("INSERT INTO users (username,email,name,password_hash,status,two_factor_enabled,force_password_change,force_two_factor_setup,device_pairing_required,created_at,updated_at) VALUES ('local-rights-subject','rights-subject@example.invalid','Lokaler Rechte-Testbenutzer',?,'active',0,0,0,0,NOW(),NOW())");
        $s->execute([password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);$user=(int)$pdo->lastInsertId();
    }
    $user=(int)$user;
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) SELECT $user,$w,'active' WHERE NOT EXISTS (SELECT 1 FROM user_tenant_memberships WHERE user_id=$user AND tenant_id=$w)");
    $pdo->exec("INSERT INTO tenant_roles (tenant_id,code,name) SELECT $w,'local-permission-reader','Lokale Testrolle: Leser' WHERE NOT EXISTS (SELECT 1 FROM tenant_roles WHERE tenant_id=$w AND code='local-permission-reader')");
    $role=(int)$pdo->query("SELECT id FROM tenant_roles WHERE tenant_id=$w AND code='local-permission-reader'")->fetchColumn();
    $pdo->exec("INSERT INTO tenant_role_permissions SELECT $w,$role,'offers',2 WHERE NOT EXISTS (SELECT 1 FROM tenant_role_permissions WHERE tenant_id=$w AND role_id=$role AND scope_code='offers')");
    $pdo->exec("INSERT INTO tenant_user_roles SELECT $user,$w,$role WHERE NOT EXISTS (SELECT 1 FROM tenant_user_roles WHERE user_id=$user AND tenant_id=$w AND role_id=$role)");
    $pdo->commit();
} catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();throw $e; }
$env=$runtime.'/site/.env';
$contents=(string)file_get_contents($env);
$contents=preg_replace('/^TENANT_PERMISSION_UI=.*\R?/m','',$contents);
file_put_contents($env,rtrim($contents)."\nTENANT_PERMISSION_UI=1\n");chmod($env,0600);
echo json_encode(['url'=>'http://127.0.0.1:8088/system/tenant-permissions?tenant='.$w.'&scope=offers','synthetic_user_id'=>$user,'synthetic_role_id'=>$role])."\n";
