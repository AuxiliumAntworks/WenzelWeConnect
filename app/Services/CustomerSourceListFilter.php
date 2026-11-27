<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Kundenlistenfilter „Adressabgleich“ (Adresspool Paket 4b, Entscheidung 16, Designfreigabe 23.11.2026).
 * „Prüfung erforderlich“ und „Abgleich offen“ live aus dem Unternehmen; TL-/VIES-Abweichung aus der täglichen Vorberechnung
 * (customer_source_flags, Stand letzter Abgleich), TL je sichtbarem Mandanten.
 */
final class CustomerSourceListFilter
{
    /** @return array<string,string> leer, solange die Migrationen fehlen (Feld wird dann nicht angezeigt) */
    public static function options(PDO $pdo): array
    {
        if (!DatabaseSchema::hasColumn($pdo, 'customers', 'source_review_reason')) return [];
        $options = ['review' => 'Prüfung erforderlich (für Angebote gesperrt)', 'match_open' => 'Abgleich offen'];
        if (DatabaseSchema::tableExists($pdo, 'customer_source_flags')) {
            $options += ['tl' => 'Hauptadresse weicht von Translogica ab', 'vies' => 'Hauptadresse weicht von VIES ab', 'any' => 'Irgendeine Abweichung'];
        }
        return $options;
    }

    /**
     * @param list<int>|null $tenants sichtbare Mandanten (null = alle)
     * @return array{0:string,1:array<string,mixed>}
     */
    public static function condition(PDO $pdo, string $kind, ?array $tenants): array
    {
        // Gesperrt wie CustomerSourceReview: Prüfgrund offen und die UID ist laut letzter VIES-Prüfung nicht gültig.
        $uid = "UPPER(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(c.uid_number,''),' ',''),'.',''),'-',''),'/',''))";
        $review = "(c.source_review_reason IS NOT NULL AND c.source_review_done_at IS NULL AND NOT EXISTS (SELECT 1 FROM customer_vat_checks vr WHERE vr.is_valid = 1 AND vr.id = "
            ."(SELECT MAX(vm.id) FROM customer_vat_checks vm WHERE vm.check_ok = 1 AND vm.uid_checked = $uid COLLATE utf8mb4_general_ci)))";
        $matchOpen = '(c.source_match_open = 1 AND c.source_review_done_at IS NULL)';
        $params = [];
        $tenantSql = '';
        if ($tenants !== null) {
            $names = [];
            foreach (array_values($tenants) as $i => $tenant) { $names[] = ':address_check_tenant_'.$i; $params[':address_check_tenant_'.$i] = (int)$tenant; }
            $tenantSql = $names === [] ? ' AND 1 = 0' : ' AND fl.tenant_id IN ('.implode(',', $names).')';
        }
        $tl = "EXISTS (SELECT 1 FROM customer_source_flags fl WHERE fl.customer_id = c.id AND fl.kind = 'tl'$tenantSql)";
        $vies = "EXISTS (SELECT 1 FROM customer_source_flags fv WHERE fv.customer_id = c.id AND fv.kind = 'vies')";
        return match ($kind) {
            'review' => [$review, []],
            'match_open' => [$matchOpen, []],
            'tl' => [$tl, $params],
            'vies' => [$vies, []],
            default => ["($review OR $matchOpen OR $tl OR $vies)", $params],
        };
    }
}
