<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\{Database,DatabaseSchema};

/** Atomic document release, independent of offer routes; an activated boundary never falls back. */
final class TenantCustomerDocumentMode
{
    public static function enabled(): bool
    {
        if (OfferReadMode::enabled()) return true;
        $binding=self::binding();return $binding!==null && $binding['activated_at']!==null && (int)$binding['is_enabled']===1;
    }
    public static function selected(): bool
    {
        if (OfferReadMode::enabled()) return true;
        return (self::binding()['activated_at']??null)!==null;
    }
    private static function binding(): ?array
    {
        $pdo=Database::optionalPdo()??Database::pdo();
        if (!DatabaseSchema::cachedTableExists($pdo,'tenant_document_legacy_binding')) return null;
        $q=$pdo->query('SELECT is_enabled,activated_at FROM tenant_document_legacy_binding WHERE id=1');return $q->fetch(\PDO::FETCH_ASSOC)?:null;
    }
}
