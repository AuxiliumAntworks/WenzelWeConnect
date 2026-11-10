<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;

/**
 * Previous (legacy owner) offer path: offer templates and text templates owned by another tenant stay invisible and
 * unchangeable there (finding 05.11.2026: the start value copies of a further tenant appeared as duplicates).
 * Tariff sets (decision W4, 05.11.2026): a set imported in another tenant's offer belongs to that tenant and stays out
 * of the legacy owner's selection lists. Unregistered rows keep their previous visibility; tenant mode keeps filtering
 * through TenantOfferResources.
 * Offering companies (decision E1, 09.11.2026): a company owned by another tenant (e.g. WeCombi GmbH) is not offered on
 * the previous path; its offers are created in that tenant's workspace.
 */
final class LegacyOfferResourceFilter
{
    private const KINDS = ['template','text_template','tariff','company'];

    /** SQL condition for "<alias>.id"; empty while the ownership table does not exist yet. */
    public static function condition(PDO $pdo, string $kind, string $alias): string
    {
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unbekannte Angebotsressource.');
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new InvalidArgumentException('Ungültiger Tabellenalias.');
        if (!DatabaseSchema::cachedTableExists($pdo, 'tenant_offer_resources')) return '';
        $owner = TenantLegacyOwner::id($pdo);
        return " AND NOT EXISTS(SELECT 1 FROM tenant_offer_resources legacy_owner WHERE legacy_owner.resource_kind='".$kind."'"
            ." AND legacy_owner.resource_id=".$alias.".id AND legacy_owner.owner_tenant_id<>".$owner.")";
    }

    /**
     * Selection lists used on both paths (decision W4): in the tenant offer path only rows owned by or granted to the
     * current tenant (same rule as TenantOfferResources::permitted), otherwise the legacy condition above.
     */
    public static function scope(PDO $pdo, string $kind, string $alias): string
    {
        $tenant = LegacyOfferTenantGate::tenant();
        if ($tenant === null) return self::condition($pdo, $kind, $alias);
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unbekannte Angebotsressource.');
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new InvalidArgumentException('Ungültiger Tabellenalias.');
        $own = "EXISTS(SELECT 1 FROM tenant_offer_resources tenant_scope WHERE tenant_scope.resource_kind='".$kind."'"
            ." AND tenant_scope.resource_id=".$alias.".id AND (tenant_scope.owner_tenant_id=".$tenant
            ." OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants tenant_grant WHERE tenant_grant.resource_kind=tenant_scope.resource_kind"
            ." AND tenant_grant.resource_id=tenant_scope.resource_id AND tenant_grant.tenant_id=".$tenant.")))";
        // User decision 09.11.2026: the legacy owner's catalog tariff sets are readable by every tenant.
        if ($kind === 'tariff') return ' AND ('.$own.' OR '.TenantOfferResources::sharedTariffCondition($pdo, $alias).')';
        return ' AND '.$own;
    }

    /** Decision W4: registers a tariff set created by an import in the tenant offer path as the tenant's own. */
    public static function ownImported(PDO $pdo, int $setId): void
    {
        $tenant = LegacyOfferTenantGate::tenant();
        if ($tenant === null || $setId < 1) return;
        $pdo->prepare("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('tariff',?,?)")->execute([$setId, $tenant]);
    }
}
