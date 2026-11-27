<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Wenzel-Umschaltung Angebote (Nutzerentscheidung W10, 26.11.2026): Die bestehenden unbefristeten Portal-Links des
 * Bestandsmandanten (offers.public_access_token, aktiv, 48 Hex-Zeichen) erhalten im Mandantenweg ihre Bindung in
 * tenant_offer_public_links. Bindet nur fehlende Links, ändert keine Angebote und erzeugt keine Tokens. Aufgerufen in
 * der Freigabe-Aktion (TenantAreaReleases::change) für Links, die nach Migration 564 im bisherigen Weg entstanden sind.
 */
final class TenantLegacyPublicLinkBinding
{
    /** @return int Anzahl neu gebundener Links */
    public static function bind(PDO $pdo, int $tenant): int
    {
        if (!DatabaseSchema::tableExists($pdo, 'tenant_offer_public_links')) return 0;
        $statement = $pdo->prepare("INSERT IGNORE INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled)
            SELECT SHA2(o.public_access_token,256),o.tenant_id,o.id,1 FROM offers o
            WHERE o.tenant_id=? AND o.public_access_enabled=1 AND o.public_access_token REGEXP '^[a-f0-9]{48}$'");
        $statement->execute([$tenant]);
        return $statement->rowCount();
    }
}
