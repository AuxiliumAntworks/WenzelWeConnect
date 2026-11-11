<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Nutzerentscheidung 09.11.2026: Zonenangaben, die nicht eindeutig als PLZ
 * erkennbar sind, gelten in allen Zonen-Importformaten als Freitext. Eindeutig
 * sind 1–5 Ziffern, optional mit x-Platzhaltern (9xxx, 80xx), optional mit
 * „PLZ“ davor, als Bereich (80-90, 80xx–81xx) und als Liste mit , ; /.
 * Enthält eine Tabelle auch nur eine nicht eindeutige Angabe, werden alle
 * Zonen als Freitext übernommen; Zeilen einer Zone werden mit Komma verbunden.
 */
final class FreightMatrixZoneText
{
    /** Bisher bereits als Textzonen gespeicherte Schemata. */
    public const SCHEMAS = ['pallet_weight_text_zones', 'pallet_tier_text_zones', 'freight_weight_text_zones'];

    public static function isTextZones(array $validation): bool
    {
        return in_array(($validation['schema'] ?? ''), [...self::SCHEMAS, ...FreightMatrixBundleParser::SCHEMAS], true)
            || !empty($validation['metadata']['text_zones']);
    }

    /**
     * Nutzerentscheidung 10.11.2026: Zeilenumbrüche innerhalb einer Zelle trennen
     * Angaben wie Zeilen („Steiermark⏎Süd-Burgenland“ → „Steiermark, Süd-Burgenland“).
     * @return list<string> bereinigte, nicht leere Zeilen der Zelle
     */
    public static function lines(string $cell): array
    {
        $parts = preg_split('/\r\n|\r|\n/u', $cell) ?: [$cell];
        return array_values(array_filter(array_map([ZoneModelService::class, 'cleanCell'], $parts), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Zonentext einer Zelle: Zeilen der Zelle mit „, “ verbunden (10.11.2026). Endet eine
     * Zeile bereits mit „,“, „;“ oder „/“ (Excel: „10-28,⏎70-75“), wird kein Komma ergänzt.
     */
    public static function label(string $cell): string
    {
        $label = '';
        foreach (self::lines($cell) as $line) {
            $label = $label === '' ? $line : $label.(preg_match('/[,;\/]$/u', $label) ? ' ' : ', ').$line;
        }
        return $label;
    }

    public static function isPostal(string $cell): bool
    {
        $cell = self::label($cell);
        // Nutzerentscheidung 10.11.2026: Punkte als Platzhalter („80..“, „10..-12..“) sind PLZ.
        $token = '(?=[0-9x]{1,5}(?![0-9x]))\d+x*\.*';
        $item = '(?:PLZ\.?\s*)?'.$token.'(?:\s*[-–—]\s*'.$token.')?';
        if ($cell === '' || preg_match('/^'.$item.'(?:\s*[,;\/]\s*'.$item.')*$/iuD', $cell) !== 1) { return false; }
        // A range is only unambiguous with the same number of places on both sides.
        preg_match_all('/([0-9x]+)\.*\s*[-–—]\s*([0-9x]+)/iu', $cell, $ranges, PREG_SET_ORDER);
        foreach ($ranges as $range) {
            if (strlen($range[1]) !== strlen($range[2])) { return false; }
        }
        return true;
    }

    /** True when a recognised PLZ range runs downwards, e.g. „90-80“. */
    public static function hasDescendingRange(string $cell): bool
    {
        preg_match_all('/([0-9x]{1,5})\.*\s*[-–—]\s*([0-9x]{1,5})/iu', self::label($cell), $ranges, PREG_SET_ORDER);
        foreach ($ranges as $range) {
            [$from] = ZoneModelService::postalCodeTokenBounds($range[1]);
            [, $to] = ZoneModelService::postalCodeTokenBounds($range[2]);
            if (strlen($from) === strlen($to) && (int)$from > (int)$to) { return true; }
        }
        return false;
    }

    public static function hasText(string $cell): bool
    {
        return preg_match('/\p{L}/u', preg_replace('/€|\bEUR\b|\bPLZ\b\.?/iu', '', $cell) ?? $cell) === 1;
    }

    public static function validLabel(string $label): bool
    {
        return $label !== '' && mb_strlen($label) <= 120 && !preg_match('/[<>\x00-\x1f\x7f]|^Zone\s+\d+$/iu', $label);
    }

    /** True when every filled cell is a clear PLZ (and at least one is filled). */
    public static function allPostal(array $cells): bool
    {
        $filled = array_filter(array_map('strval', $cells), static fn(string $cell): bool => trim($cell) !== '');
        return $filled && !array_filter($filled, static fn(string $cell): bool => !self::isPostal($cell));
    }

    /**
     * $rows: geography rows with one cell per zone in zone order.
     * Returns null when every filled cell is a clear PLZ (keep the PLZ rows),
     * otherwise the free-text label per zone number.
     */
    public static function labels(array $rows, array $zoneNumbers, array &$errors): ?array
    {
        $cells = array_merge([], ...array_map(static fn($row): array => array_values((array)$row), array_values($rows)));
        $hasFilled = (bool)array_filter($cells, static fn($cell): bool => trim((string)$cell) !== '');
        if (!$hasFilled || self::allPostal($cells)) { return null; }
        $labels = [];
        foreach (array_values($zoneNumbers) as $offset => $zone) {
            $parts = [];
            foreach ($rows as $row) {
                // 10.11.2026: Zeilenumbrüche innerhalb der Zelle wie eigene Zeilen.
                $cell = self::label((string)(array_values((array)$row)[$offset] ?? ''));
                if ($cell !== '') { $parts[] = $cell; }
            }
            $label = implode(', ', $parts);
            if (!self::validLabel($label)) {
                $errors[] = 'Zone '.$zone.': Zonenbezeichnung fehlt oder ist ungültig (1 bis 120 Zeichen, ohne spitze Klammern).';
            }
            $labels[(int)$zone] = $label;
        }
        return $labels;
    }

    /** Applies free-text labels to a validation result; PLZ rows are dropped, never mixed. */
    public static function apply(array $result, array $labels): array
    {
        unset($result['metadata']['plz_rows']);
        $result['metadata']['zone_labels'] = $labels;
        $result['metadata']['text_zones'] = 1;
        $result['warnings'] = array_values(array_unique([...(array)($result['warnings'] ?? []), 'Textzonen ohne PLZ-Zuordnung; es werden keine Postleitzahlbereiche abgeleitet.']));
        return $result;
    }
}
