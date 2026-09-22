<?php
declare(strict_types=1);
// The included setup verifies markers, datadir, socket-only mode and synthetic data.
require __DIR__.'/prepare-permission-ui.php';
require_once dirname(__DIR__,2).'/app/Tenancy/OfferActionCatalog.php';
require_once dirname(__DIR__,2).'/app/Tenancy/OfferRoleDraftCatalog.php';
$pdo->beginTransaction();
try {
    foreach(App\Tenancy\OfferRoleDraftCatalog::ROLES as $code=>$name) {
        $stmt=$pdo->prepare('INSERT INTO tenant_roles (tenant_id,code,name) SELECT ?,?,? WHERE NOT EXISTS (SELECT 1 FROM tenant_roles WHERE tenant_id=? AND code=?)');
        $stmt->execute([$w,$code,$name,$w,$code]);
    }
    // No user assignment, action grant or data-level grant is inferred from these draft roles.
    $pdo->commit();
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
echo "Rollenentwürfe: http://127.0.0.1:8088/system/tenant-role-actions?tenant=$w\n";
