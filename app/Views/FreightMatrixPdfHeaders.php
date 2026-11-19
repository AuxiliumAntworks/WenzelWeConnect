<?php
declare(strict_types=1);
namespace App\Views;

/** Presentation only: never modifies stored zone labels or tariffs. */
final class FreightMatrixPdfHeaders
{
    public static function rowLabel(string $label, ?array $weightHeaders): string
    {
        return ($weightHeaders ? str_repeat("\n", substr_count(reset($weightHeaders), "\n")) : '').$label;
    }

    /**
     * Nutzerauftrag 12.11.2026 (alle PDF-Vorlagen): Ein Zonenname ohne „Zone“ und
     * ohne reine Zahl (z. B. „Graz“, „Steiermark, Rest“) ist ein Gebiets-Freitext.
     * Er steht nicht mehr im Kopf („Zone Graz“), sondern in der zweiten Zeile.
     */
    public static function zoneArea(array $zone, string $basis): string
    {
        if (in_array($basis, ['PARCEL_COUNTRIES', 'IBC_DESTINATIONS', \App\Services\FreightMatrixPalletToll::BASIS], true)) return '';
        if ((int)($zone['zone_number'] ?? 0) < 1) return '';
        $label = trim((string)($zone['label'] ?? ''));
        if ($label === '' || preg_match('/zone/iu', $label) || preg_match('/^\d+$/D', $label)) return '';
        return $label;
    }

    /** Kopf einer Zonenspalte: bei Gebiets-Freitext „Zone <Nummer>“, sonst wie bisher. */
    public static function zoneHeading(array $zone, string $basis): string
    {
        if (self::zoneArea($zone, $basis) !== '') return 'Zone '.(int)$zone['zone_number'];
        $label = trim((string)($zone['label'] ?? ''));
        if (!in_array($basis, ['PARCEL_COUNTRIES', 'IBC_DESTINATIONS', \App\Services\FreightMatrixPalletToll::BASIS], true) && $label !== '' && !preg_match('/zone/i', $label)) $label = 'Zone '.$label;
        return $label;
    }

    /**
     * Zweite Kopfzeile (12.11.2026): je Zone Gebiet und/oder PLZ untereinander.
     * @return array{label:string,cells:array<int|string,list<string>>}|null Null ohne Gebiet und PLZ.
     */
    public static function areaRow(array $zones, string $basis, bool $weightColumns): ?array
    {
        $hasArea = false;
        $hasPlz = false;
        $cells = [];
        foreach ($zones as $key => $zone) {
            $area = $weightColumns ? '' : self::zoneArea($zone, $basis);
            $plz = trim((string)($zone['plz'] ?? ''));
            $lines = [];
            if ($area !== '') { $hasArea = true; $lines = \App\Views\OfferFreightPdfRenderer::plzLines($area); }
            if ($plz !== '') { $hasPlz = true; $lines = array_merge($lines, \App\Views\OfferFreightPdfRenderer::plzLines($plz)); }
            $cells[$key] = $lines;
        }
        if (!$hasArea && !$hasPlz) return null;
        return ['label' => $hasArea ? ($hasPlz ? 'Gebiet / PLZ' : 'Gebiet') : 'PLZ', 'cells' => $cells];
    }

    /** @return array<int|string,string>|null Null keeps non-weight matrices unchanged. */
    public static function weightColumns(array $zones): ?array
    {
        if (!$zones) return null;
        $columns = [];
        $hasCollection = false;
        foreach ($zones as $key => $zone) {
            $label = trim((string)($zone['label'] ?? ''));
            if (!preg_match('/^(?:Zone\s+)?(?:(Rückholer)\s*(?:·\s*)?)?(?:Zone\s+)?bis\s+(\d+(?:[,.]\d+)?)\s*kg$/iuD', $label, $match)) return null;
            $collection = ($match[1] ?? '') !== '';
            $columns[$key] = [$collection, $match[2].' kg'];
            $hasCollection = $hasCollection || $collection;
        }
        $headers = [];
        foreach ($columns as $key => [$collection, $weight]) {
            $headers[$key] = ($hasCollection ? ($collection ? 'Rückholer' : '')."\n" : '')."Zone bis\n".$weight;
        }
        return $headers;
    }
}
