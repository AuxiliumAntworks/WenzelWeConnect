<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Additive deployment bridge. Each INSERT names its origin explicitly. */
final class LeadCreationTenant
{
    /** Trusted SQL fragments contain only an internally resolved positive integer. */
    public static function parts(PDO $pdo, string $origin, int $originId = 0): array
    {
        if (!in_array($origin,['manual','lead','offer','outlook','public_request'],true)) throw new \InvalidArgumentException('Ungültiger Lead-Ursprung.');
        // Old schema remains usable while files and additive schema are being deployed.
        if (!DatabaseSchema::hasColumn($pdo,'leads','tenant_id')) {
            if (LeadTenantMode::enabled()) throw new RuntimeException('Lead-Mandantenschema fehlt.');
            return ['column'=>'','value'=>''];
        }
        $ownership = new LeadTenantOwnership($pdo);
        $tenant = null;
        if ($origin === 'lead' || $origin === 'offer') {
            if ($originId < 1) throw new RuntimeException('Lead-Ursprung fehlt.');
            $table = $origin === 'lead' ? 'leads' : 'offers';
            $hasTenant = DatabaseSchema::hasColumn($pdo,$table,'tenant_id');
            $s = $pdo->prepare('SELECT '.($hasTenant ? 'tenant_id' : 'NULL').' FROM '.$table.' WHERE id=?');
            $s->execute([$originId]);
            $value = $s->fetchColumn();
            if ($value === false) throw new RuntimeException('Lead-Ursprung nicht gefunden.');
            $tenant = (int)$value ?: null;
            if ($tenant === null && LeadTenantMode::enabled()) throw new RuntimeException('Lead-Ursprung ist keinem Mandanten zugeordnet.');
            // Before activation, still-unassigned historical origins are Wenzel by
            // explicit migration decision. No such fallback exists in tenant reads.
        } elseif ($origin === 'outlook' && LeadTenantMode::enabled()) {
            $tenant=(int)(new LeadMicrosoftBindings($pdo))->requireBinding($originId)['tenant_id'];
        } elseif ($origin === 'manual' && LeadTenantMode::enabled()) {
            $tenant = LeadRequestContext::access($pdo)->tenant;
        }
        $tenant ??= $ownership->legacyTenant();
        if ($tenant < 1) throw new RuntimeException('Lead-Mandant fehlt.');
        return ['column'=>',tenant_id','value'=>','.$tenant];
    }
}
