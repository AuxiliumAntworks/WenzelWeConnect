<?php
declare(strict_types=1);
// Explicitly approved lead standards; guarded synthetic local database only.
require __DIR__.'/prepare-tenant-foundation.php';
$pdo->beginTransaction();$inserted=0;
try {
    $tenant=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel' FOR UPDATE")->fetchColumn();
    if(!$tenant)throw new RuntimeException('Wenzel fixture missing');
    $s=$pdo->prepare("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND scope_code='leads'");$s->execute([$tenant]);$enabled=$s->fetchColumn();
    if($enabled!==false&&(int)$enabled!==1)throw new RuntimeException('Existing scope disabled; refusing to replace explicit configuration');
    if($enabled===false)$pdo->prepare("INSERT INTO tenant_permission_scopes VALUES(?,'leads',1)")->execute([$tenant]);
    foreach(['admin','sales_internal','disponent','sales_external'] as $code) {
        $s=$pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND code=?');$s->execute([$tenant,$code]);$role=(int)$s->fetchColumn();
        if(!$role)throw new RuntimeException('Approved role missing: '.$code);
        $s=$pdo->prepare("SELECT access_level FROM tenant_role_permissions WHERE tenant_id=? AND role_id=? AND scope_code='leads'");$s->execute([$tenant,$role]);$old=$s->fetchColumn();
        if($old!==false&&(int)$old!==3)throw new RuntimeException('Existing lead role standard differs; refusing to overwrite');
        if($old===false) {
            $pdo->prepare("INSERT INTO tenant_role_permissions VALUES(?,?,'leads',3)")->execute([$tenant,$role]);
            $pdo->prepare("INSERT INTO tenant_permission_audit(actor_id,tenant_id,scope_code,change_type,subject_id,before_level,after_level,occurred_at) VALUES(1,?,'leads','role_default',?,NULL,3,NOW(6))")->execute([$tenant,$role]);
            $inserted++;
        }
    }
    // Same synthetic administrator that manages the existing offer scope.
    $pdo->prepare("INSERT INTO tenant_permission_administrators(user_id,tenant_id,scope_code,max_access_level)
        SELECT 1,?,'leads',3 WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_administrators WHERE user_id=1 AND tenant_id=? AND scope_code='leads')")->execute([$tenant,$tenant]);
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
echo json_encode(['tenant'=>'wenzel','approved_roles'=>4,'role_defaults_inserted'=>$inserted,'user_assignments_added'=>0,'personal_overrides_changed'=>0,'permissions_url'=>'http://127.0.0.1:8088/system/tenant-permissions?tenant='.$tenant.'&scope=leads'],JSON_PRETTY_PRINT)."\n";
