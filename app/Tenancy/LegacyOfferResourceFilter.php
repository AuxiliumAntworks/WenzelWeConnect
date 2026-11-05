<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;

/**
 * Previous (legacy owner) offer path: offer templates and text templates owned by another tenant stay invisible and
 * unchangeable there (finding 05.11.2026: the start value copies of a further tenant appeared as duplicates).
 * Unregistered rows keep their previous visibility; tenant mode keeps filtering through TenantOfferResources.
 */
final class LegacyOfferResourceFilter
{
    private const KINDS = ['template','text_template'];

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
}
