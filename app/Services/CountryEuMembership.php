<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * EU-Mitgliedschaft eines Landes aus der WeConnect-Länderzuordnung (Einstellungen → Tarifländer, Kennzeichen „EU-Land“,
 * `freight_countries.is_eu`). Nutzerauftrag 19.11.2026: „EU-Land“ wird live berechnet, nicht gespeichert.
 * Eine Abfrage je Aufruf; Aufrufer laden die Liste einmal je Seitenaufruf.
 */
final class CountryEuMembership
{
    /** @return list<string> ISO-Codes aller als EU-Land gekennzeichneten Länder (Großbuchstaben, sortiert). */
    public static function codes(PDO $pdo): array
    {
        if (!DatabaseSchema::cachedTableExists($pdo, 'freight_countries') || !DatabaseSchema::cachedHasColumn($pdo, 'freight_countries', 'is_eu')) {
            return [];
        }
        $codes = [];
        foreach ($pdo->query('SELECT country_code FROM freight_countries WHERE is_eu = 1')->fetchAll(PDO::FETCH_COLUMN) as $code) {
            $code = strtoupper(trim((string)$code));
            if ($code !== '') $codes[$code] = $code;
        }
        ksort($codes, SORT_STRING);
        return array_values($codes);
    }
}
