<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * ABGESCHALTET seit 21.11.2026 (Adresspool, Entscheidung 10), siehe ACTIVE. Bisherige Regel:
 * Felder, die Translogica pflegt, sind bei verknüpften Unternehmen in WeConnect gesperrt (Nutzerentscheidung 20.11.2026,
 * alle Mandanten, für alle Benutzer einschließlich Sysadmins, serverseitig durchgesetzt):
 * - Verknüpft ist ein Unternehmen mit mindestens einer aktiven TL-Nummer in irgendeinem Mandanten.
 * - Gesperrt sind die Stammdaten Name (Kundenbezeichnung), Name 2, Straße, PLZ, Ort und Land; der TL-Matchcode ist ohnehin
 *   nur lesbar.
 * - Zahlungsziel und Skonto sind nur in Mandanten gesperrt, in denen das Unternehmen eine aktive TL-Nummer hat. Der
 *   Fakturenlauf bleibt bearbeitbar.
 * Korrekturen erfolgen in Translogica; der Import überschreibt diese Felder (TranslogicaImportWriter).
 */
final class TranslogicaFieldLock
{
    public const CUSTOMER_FIELDS = ['name', 'name_addition', 'street', 'zip', 'city', 'country_code'];
    public const HINT = 'aus Translogica';
    public const ACTIVE = false;

    /** @return array{linked:bool,tenants:list<int>} Mandanten mit aktiver TL-Nummer */
    public static function forCustomer(PDO $pdo, int $customerId): array
    {
        // Abgeschaltet (Konzept _docs/adresspool-konzept.md, Entscheidung 10 vom 21.11.2026): WeConnect führt den Adressstamm,
        // Stammdaten und Zahlungsbedingungen sind wieder bearbeitbar; kein Import überschreibt sie.
        if (!self::ACTIVE) return ['linked' => false, 'tenants' => []];
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_external_ids')) return ['linked' => false, 'tenants' => []];
        $hasTenant = DatabaseSchema::hasColumn($pdo, 'customer_external_ids', 'tenant_id');
        $s = $pdo->prepare('SELECT DISTINCT '.($hasTenant ? 'tenant_id' : 'NULL').' AS tenant_id FROM customer_external_ids'
            ." WHERE source='translogica' AND is_active=1 AND customer_id=? AND TRIM(COALESCE(source_customer_number,''))<>''");
        $s->execute([$customerId]);
        $tenants = [];
        $linked = false;
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $tenant) {
            $linked = true;
            if ($tenant !== null && (int)$tenant > 0) $tenants[] = (int)$tenant;
        }
        sort($tenants);
        return ['linked' => $linked, 'tenants' => array_values(array_unique($tenants))];
    }

    /** @param array{linked:bool,tenants:list<int>} $lock */
    public static function paymentLocked(array $lock, ?int $tenant): bool
    {
        return $tenant !== null && in_array($tenant, $lock['tenants'], true);
    }
}
