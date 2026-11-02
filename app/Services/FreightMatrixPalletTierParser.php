<?php
declare(strict_types=1);

namespace App\Services;

/** Pallet upper limits: shipment totals with text zones, or explicit unit prices with postal zones. */
final class FreightMatrixPalletTierParser
{
    private static function cells(string $line): array
    {
        return array_map(static fn(string $cell): string => preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell, FreightMatrixImportSelection::cells($line));
    }

    public static function matches(array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match('/^(?:bis\s+\d+\s*(?:Pal\.?|Palette[n]?)|Komplett(?:ladung)?)$/iu', self::cells($line)[0] ?? '')) { return true; }
        }
        return false;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = $zones = $labels = $rows = $postalRows = [];
        $lastQuantity = 0;
        $fullLoadSeen = false;
        $priceCount = 0;
        if ($basis !== '' && !in_array($basis, ['VP', 'FP'], true)) {
            $errors[] = 'Für Palettenstaffeln mit Gesamtpreisen bitte die Preisbasis „Sendungspreise“ auswählen.';
        }
        foreach ($lines as $index => $line) {
            $cells = self::cells($line);
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '' && !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $first = $cells[0] ?? '';
            $lineNo = $index + 1;
            if (!$zones) {
                if (!preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { continue; }
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (!preg_match('/^Zone\s+([1-9]\d*)$/iu', $cell, $match)) {
                        $errors[] = 'Ungültige Zonenüberschrift in Spalte '.($column + 1).'.'; continue;
                    }
                    $zone = (int)$match[1];
                    if (isset($zones[$zone])) { $errors[] = 'Zone '.$zone.' kommt mehrfach vor.'; }
                    $zones[$zone] = $column;
                    if ($column !== count($zones)) { $errors[] = 'Die Zonenspalten müssen unmittelbar aufeinander folgen.'; }
                }
                continue;
            }
            $definition = FreightMatrixShipmentTierService::definition(preg_replace('/Palette[n]?$/iu', 'Pal.', $first) ?? $first);
            if ($definition !== null) {
                $quantity = $definition['pallet_count'];
                if ($fullLoadSeen || ($quantity > 0 && $quantity <= $lastQuantity)) {
                    $errors[] = 'Zeile '.$lineNo.': Palettengrenzen müssen eindeutig und aufsteigend sein; Komplettladung darf nur einmal am Ende stehen.';
                }
                if ($quantity === 0 && $basis === 'FP') { $errors[] = 'Zeile '.$lineNo.': Komplettladung benötigt einen Sendungspreis, keinen Preis je Palette.'; }
                if ($quantity === 0) { $fullLoadSeen = true; } else { $lastQuantity = $quantity; }
                $prices = [];
                foreach ($zones as $zone => $column) {
                    $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $cells[$column] ?? '') ?? '');
                    if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Sendungspreis.';
                        $prices[$zone] = null; continue;
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                    if (abs($prices[$zone]) > 99999999.99) { $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Sendungspreis ist zu groß.'; }
                    $priceCount++;
                }
                // Use the established Stückgut/LTL upper-quantity calculation: no division.
                foreach ($prices as &$price) {
                    if ($price !== null && $basis !== 'FP') { $price = FreightMatrixShipmentTierService::total($definition, $price); }
                }
                unset($price);
                $rows[] = [
                    'line'=>$lineNo, 'row_key'=>$definition['label'], 'pallet_count'=>$quantity,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>$basis === 'FP' ? 'FP' : 'VP',
                    'label'=>$definition['label'], 'weight_from_kg'=>null, 'weight_to_kg'=>null,
                    'info'=>$basis === 'FP' ? 'Preis je Palette bis zur angegebenen Menge' : ($quantity === 0 ? 'Komplettladung' : ($definition['price_up_to_quantity'] === '1' ? 'Pauschalpreis bis zur angegebenen Menge' : 'Sendungspreis für eine Palette')),
                    'prices'=>$prices,
                ];
                $allowed = [0, ...array_values($zones)];
            } elseif (!$labels && !$rows && in_array(mb_strtolower($first), ['', 'plz', 'plz.'], true)
                && self::postalRow($cells, $zones)) {
                $postalRows[] = array_map(static fn(int $column): string => $cells[$column], array_values($zones));
                $allowed = [0, ...array_values($zones)];
            } elseif (!$labels && !$postalRows && !$rows && !preg_match('/^(?:bis\b|\d|Komplett)/iu', $first)) {
                // A blank leading cell is optional for the single region row.
                $start = $first === '' || preg_match('/^(?:PLZ|Region(?:en)?)$/iu', $first) ? 1 : 0;
                $allowed = $start === 1 ? [0] : [];
                foreach ($zones as $zone => $column) {
                    $position = $column - 1 + $start;
                    $allowed[] = $position;
                    $label = ZoneModelService::cleanCell($cells[$position] ?? '');
                    if ($label === '' || mb_strlen($label) > 120 || !preg_match('/\p{L}/u', $label) || preg_match('/[<>\x00-\x1f]|^Zone\s+\d+$|^\d+xx/iu', $label)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Regionsbezeichnung fehlt oder ist ungültig (maximal 120 Zeichen).';
                    }
                    $labels[$zone] = $label;
                }
            } else {
                $errors[] = 'Zeile '.$lineNo.': Erwartet wird „1 Pal.“, „bis 3 Pal.“ oder „Komplett“ mit Sendungsgesamtpreisen.';
                continue;
            }
            foreach ($cells as $column => $cell) {
                if ($cell !== '' && !in_array($column, $allowed, true)) { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.'; }
            }
        }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        if (!$labels && !$postalRows) { $errors[] = 'Die Regionsbezeichnungen oder PLZ-Bereiche der Zonen fehlen.'; }
        if ($basis === 'FP' && !$postalRows) { $errors[] = 'Für Palettenstaffeln mit Gesamtpreisen bitte die Preisbasis „Sendungspreise“ auswählen.'; }
        if (!$rows) { $errors[] = 'Keine Palettenstaffeln erkannt.'; }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>$postalRows ? ['PLZ-Zuordnung aus der Tabelle; „bis“ bezeichnet die Palettenobergrenze. Preise bleiben unverändert; Land und Lademittel kommen aus den Importangaben.'] : ['Textzonen ohne PLZ-Zuordnung; es werden keine Postleitzahlbereiche abgeleitet.', 'Unveränderte Gesamtpreise je Sendung; „bis“ bezeichnet eine Palettenobergrenze, „Komplett“ eine Komplettladung. Land und Lademittel kommen aus den Importangaben.'],
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>$priceCount,
            'raw'=>$input, 'schema'=>$postalRows ? 'pallet_tier_postal_zones' : 'pallet_tier_text_zones', 'uses_selected_matrix_country'=>true, 'price_basis'=>$basis === 'FP' ? 'FP' : 'VP',
            'metadata'=>($postalRows ? ['plz_rows'=>$postalRows] : ['zone_labels'=>$labels]) + ['preis'=>$basis === 'FP' ? 'Palettenpreise' : 'Gesamtpreise je Sendung / Palettenstaffel'],
        ];
    }
    /** Require complete postal cells; never extract incidental numbers from region names. */
    private static function postalRow(array $cells, array $zones): bool
    {
        foreach ($zones as $column) {
            $value = $cells[$column] ?? '';
            if (!preg_match('/^(?:PLZ\.?\s*)?\d{1,5}x{0,5}(?:\s*[-–—]\s*\d{1,5}x{0,5})?(?:\s*[,;\/]\s*\d{1,5}x{0,5}(?:\s*[-–—]\s*\d{1,5}x{0,5})?)*$/iuD', $value)
                || !ZoneModelService::parsePostalCodeCell($value)) { return false; }
        }
        return (bool)$zones;
    }

}
