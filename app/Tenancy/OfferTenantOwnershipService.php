<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Resolves the mandatory owner tenant for newly created offers. */
final class OfferTenantOwnershipService
{
    public static function forCreate(PDO $pdo, ?int $requestedTenantId, ?int $sourceTenantId = null): ?int
    {
        if ($requestedTenantId !== null && $requestedTenantId < 1) {
            throw new \InvalidArgumentException('Ungültiger Angebotsmandant.');
        }
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')) {
            return $requestedTenantId;
        }
        if ($requestedTenantId !== null) {
            return $requestedTenantId;
        }
        if ($sourceTenantId !== null && $sourceTenantId > 0) {
            return $sourceTenantId;
        }
        if (!DatabaseSchema::tableExists($pdo, 'app_tenants')) {
            throw new RuntimeException('Die Angebots-Mandantenzuordnung ist unvollständig: app_tenants fehlt.');
        }

        $stmt = $pdo->prepare("SELECT id FROM app_tenants WHERE code='wenzel' LIMIT 1");
        $stmt->execute();
        $tenantId = (int)($stmt->fetchColumn() ?: 0);
        if ($tenantId < 1) {
            throw new RuntimeException('Der primäre Mandant Wenzel fehlt; das Angebot wurde nicht angelegt.');
        }
        return $tenantId;
    }
}
