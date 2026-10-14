<?php
declare(strict_types=1);
require __DIR__.'/prepare-offer-action-standards.php';
$pdo->beginTransaction();
try {
    // This verified runtime contains synthetic data only; production backfill is a separate operation.
    $pdo->prepare('UPDATE customers SET tenant_id=? WHERE tenant_id IS NULL')->execute([$w]);
    // Migration 024 can run before this synthetic seed receives its tenant. Create the
    // parent relation first; never overwrite an existing relation on a repeat setup.
    $pdo->prepare("INSERT INTO customer_tenant_relations (tenant_id,customer_id,status,customer_type,created_by) SELECT c.tenant_id,c.id,c.status,c.customer_type,1 FROM customers c WHERE c.tenant_id=? AND NOT EXISTS (SELECT 1 FROM customer_tenant_relations r WHERE r.tenant_id=c.tenant_id AND r.customer_id=c.id)")->execute([$w]);
    $pdo->prepare('UPDATE offers o JOIN customers c ON c.id=o.customer_id AND c.tenant_id=? SET o.tenant_id=? WHERE o.tenant_id IS NULL')->execute([$w,$w]);
    foreach(App\Tenancy\OfferRoleDraftCatalog::ROLES as $code=>$name){
        $mode=in_array($code,['viewer','sales_external'],true)?'all_read':'all_write';
        $stmt=$pdo->prepare('INSERT INTO tenant_role_offer_scopes (tenant_id,role_id,scope_mode) SELECT r.tenant_id,r.id,? FROM tenant_roles r WHERE r.tenant_id=? AND r.code=? AND NOT EXISTS (SELECT 1 FROM tenant_role_offer_scopes s WHERE s.tenant_id=r.tenant_id AND s.role_id=r.id)');$stmt->execute([$mode,$w,$code]);
    }
    // Explicit assignment for our synthetic administrator, not a legacy-role inference.
    $stmt=$pdo->prepare("INSERT INTO tenant_user_roles (user_id,tenant_id,role_id) SELECT 1,r.tenant_id,r.id FROM tenant_roles r WHERE r.tenant_id=? AND r.code='admin' AND NOT EXISTS (SELECT 1 FROM tenant_user_roles ur WHERE ur.user_id=1 AND ur.tenant_id=r.tenant_id AND ur.role_id=r.id)");$stmt->execute([$w]);
    // Only the known synthetic first offer has a verified creator. No generic created_by backfill.
    $stmt=$pdo->prepare('INSERT INTO tenant_offer_creators (tenant_id,offer_id,user_id) SELECT ?,o.id,1 FROM offers o WHERE o.id=1 AND o.tenant_id=? AND NOT EXISTS (SELECT 1 FROM tenant_offer_creators c WHERE c.tenant_id=o.tenant_id AND c.offer_id=o.id)');$stmt->execute([$w,$w]);
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
echo "Lesepilot: http://127.0.0.1:8088/system/tenant-offers?tenant=$w\nKundenbetreuer-Einstellung: http://127.0.0.1:8088/system/tenant-offer-settings?tenant=$w\n";

if (in_array('--connect-reads', $argv, true)) {
    $envPath = $runtime.'/site/.env';
    $contents = (string)file_get_contents($envPath);
    $contents = preg_replace('/^TENANT_OFFER_READS=.*\R?/m', '', $contents);
    file_put_contents($envPath, rtrim($contents)."\nTENANT_OFFER_READS=1\n", LOCK_EX);
    echo "Bestehende Übersicht lokal angeschlossen: http://127.0.0.1:8088/system/offers?tenant=$w\n";
}
