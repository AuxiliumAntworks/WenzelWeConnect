<?php
declare(strict_types=1);

namespace App\Services;

/** Pallet upper limits: shipment totals with text zones, or explicit unit prices with postal zones. */
final class FreightMatrixPalletTierParser
{
    /** Nutzerentscheidung 09.11.2026: „Eup“/„Europalette“ gilt wie „Pal.“ und wird als „Pal.“ gespeichert. */
    private const UNIT = '(?:Pal\.?|Palette[n]?|Eup\.?|Europalette[n]?)';

    private static function cells(string $line): array
    {
        return array_map(static fn(string $cell): string => preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell, FreightMatrixImportSelection::cells($line));
    }

    /** Nutzerentscheidung 09.11.2026: weight, length and currency words are never a load unit. */
    private const NOT_A_UNIT = '/^(?:kg|t|to|tonnen?|ldm|lademeter|cbm|m³|m3|m|€|eur|euro)\.?$/iu';

    public static function matches(array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match('/^(?:bis\s+\d+\s*'.self::UNIT.'|Komplett(?:ladung)?)$/iu', self::cells($line)[0] ?? '')) { return true; }
        }
        return false;
    }

    /**
     * Nutzerentscheidung 09.11.2026: with an explicitly chosen price basis
     * (Palettenpreise/Sendungspreise) quantity tiers may name any load unit
     * („1 IBC“, „bis 3 IBC“, „ab 6 IBC“) or none („bis 3“). The unit is
     * matched against the load-unit catalog on import, never here.
     */
    public static function matchesAnyUnit(array $lines): bool
    {
        foreach ($lines as $line) {
            $tier = self::tier(self::cells($line)[0] ?? '');
            if ($tier !== null && $tier['prefix'] !== '') { return true; }
        }
        return false;
    }

    /**
     * @return array{prefix:string,quantity:int,unit:string,pallet:bool,per_unit:bool}|null quantity 0 = Komplettladung.
     * per_unit: Zusatz „je <Lademittel>“ (Nutzerentscheidung 26.11.2026); der Zusatz muss zum Lademittel der Zeile passen.
     */
    public static function tier(string $first): ?array
    {
        $first = trim(preg_replace('/\s+/u', ' ', $first) ?? $first);
        if (preg_match('/^Komplett(?:ladung)?$/iu', $first)) { return ['prefix'=>'', 'quantity'=>0, 'unit'=>'', 'pallet'=>true, 'per_unit'=>false]; }
        $perUnit = false;
        if (preg_match('/^(.+?)\s+je\s+(\p{L}[\p{L}\p{N}.\-\/ ]{0,39})$/iu', $first, $je) && preg_match('/^(?:(?:bis|ab)\s+)?[1-9]\d{0,4}\b/iu', $je[1])) {
            $base = self::tier($je[1]);
            if ($base === null || $base['quantity'] === 0) { return null; }
            $perUnitText = trim($je[2]);
            $pallet = preg_match('/^'.self::UNIT.'$/iu', $perUnitText) === 1;
            if ($base['unit'] === '') {
                if (!preg_match('/^Lademittel$/iu', $perUnitText)) { $base['unit'] = $perUnitText; $base['pallet'] = $pallet; }
            } elseif (mb_strtolower($base['unit']) !== mb_strtolower($perUnitText) && !($base['pallet'] && $pallet)) {
                return null;
            }
            return ['per_unit'=>true] + $base;
        }
        if (!preg_match('/^(?:(bis|ab)\s+)?([1-9]\d{0,4})(?:\s*(\p{L}[\p{L}\p{N}.\-\/ ]{0,39}))?$/iu', $first, $match)) { return null; }
        $unit = trim($match[3] ?? '');
        if ($unit !== '' && preg_match(self::NOT_A_UNIT, $unit)) { return null; }
        return ['prefix'=>mb_strtolower($match[1] ?? ''), 'quantity'=>(int)$match[2], 'unit'=>$unit,
            'pallet'=>$unit !== '' && preg_match('/^'.self::UNIT.'$/iu', $unit) === 1, 'per_unit'=>$perUnit];
    }

    public static function validate(string $input, array $lines, string $basis = '', bool $anyUnit = false): array
    {
        $errors = $zones = $labels = $rows = $postalRows = [];
        $lastQuantity = 0;
        $fullLoadSeen = false;
        $tierUnit = null;
        // Nutzerentscheidung 26.11.2026: Enthält die Tabelle irgendwo „je <Lademittel>“, gilt nur diese ausdrückliche
        // Kennzeichnung („ab N“ ohne „je“ = Sendungspreis ab N). Ohne „je“ bleibt E15: VP-„ab“ = je Lademittel.
        $explicitPerUnit = $anyUnit && (bool)array_filter($lines, static fn(string $line): bool => (self::tier(self::cells($line)[0] ?? '')['per_unit'] ?? false) === true);
        $shiftedHeader = false;
        $labelStart = 1;
        $hintColumn = null;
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
                // Nutzerentscheidung 09.11.2026: a header starting in column 1 is a clear error, never shifted.
                if (!$shiftedHeader && preg_match('/^Zone\s+[1-9]\d*$/iu', $first)) {
                    $errors[] = 'Zeile '.$lineNo.': In der Kopfzeile muss die erste Zelle leer bleiben; die Zonen beginnen in Spalte 2.';
                    $shiftedHeader = true;
                }
                if (!preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { continue; }
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (FreightMatrixRowHint::takeHeader($cell, $column, $zones ? max($zones) : null, $hintColumn, $errors)) { continue; }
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
            $tier = self::tier($first);
            // Without an explicit basis only the established pallet notations are tiers.
            if ($tier !== null && !$anyUnit && (!$tier['pallet'] || $tier['per_unit'])) { $tier = null; }
            $definition = null;
            // Nutzerentscheidung 10.11.2026: nur „x Lademittel“, „bis x Lademittel“ und
            // „ab x Lademittel“. „x Lademittel“ ist auch in Staffeltabellen für jede Menge
            // zulässig (genau diese Menge, Preis unverändert gemäß Preisbasis).
            $exact = $tier !== null && $anyUnit && $tier['prefix'] === '' && $tier['quantity'] > 1;
            if ($exact) {
                $definition = ['label'=>$tier['quantity'].' Pal.', 'pallet_count'=>$tier['quantity'], 'spot_type'=>'piecegut', 'quantity'=>$tier['quantity'], 'price_up_to_quantity'=>'0'];
            } elseif ($tier !== null && $tier['prefix'] !== 'ab') {
                $definition = FreightMatrixShipmentTierService::definition($tier['quantity'] === 0 ? 'Komplett' : ($tier['prefix'] === 'bis' ? 'bis ' : '').$tier['quantity'].' Pal.');
            } elseif ($tier !== null && $anyUnit) {
                // „ab N“: price per load unit from N upwards (checked against the basis below).
                $definition = ['label'=>'ab '.$tier['quantity'].' Pal.', 'pallet_count'=>$tier['quantity'], 'spot_type'=>'piecegut', 'quantity'=>$tier['quantity'], 'price_up_to_quantity'=>'0'];
            }
            if ($definition !== null) {
                $quantity = $definition['pallet_count'];
                $isFrom = $tier['prefix'] === 'ab';
                $generic = $anyUnit && $quantity > 0 && !$tier['pallet'];
                // Nutzerentscheidung 26.11.2026: „ab N“ in jeder Zeile (gilt bis zur nächsten Grenze); Mengen bleiben aufsteigend.
                if ($fullLoadSeen || ($quantity > 0 && $quantity <= $lastQuantity)) {
                    $errors[] = $anyUnit
                        ? 'Zeile '.$lineNo.': Mengengrenzen müssen eindeutig und aufsteigend sein; Komplettladung darf nur einmal am Ende stehen.'
                        : 'Zeile '.$lineNo.': Palettengrenzen müssen eindeutig und aufsteigend sein; Komplettladung darf nur einmal am Ende stehen.';
                }
                if ($quantity === 0 && $basis === 'FP') { $errors[] = 'Zeile '.$lineNo.': Komplettladung benötigt einen Sendungspreis, keinen Preis je Palette.'; }
                // Nutzerentscheidung 10.11.2026: „ab …“ auch bei Sendungspreisen; der Preis gilt je Lademittel und bleibt unverändert.
                if ($isFrom && !in_array($basis, ['FP', 'VP'], true)) { $errors[] = 'Zeile '.$lineNo.': „ab …“ ist nur mit der Preisbasis „Palettenpreise“ oder „Sendungspreise“ (Preis je Lademittel) zulässig.'; }
                if ($anyUnit && $quantity > 0) {
                    // One table, one load unit: rows without a unit use the selected one.
                    $unitKey = $tier['pallet'] ? 'pal.' : mb_strtolower($tier['unit']);
                    if ($unitKey !== '' && $tierUnit !== null && $tierUnit['key'] !== $unitKey) {
                        $errors[] = 'Zeile '.$lineNo.': Lademittel „'.$tier['unit'].'“ weicht von „'.$tierUnit['unit'].'“ ab. Eine Tabelle darf nur ein Lademittel enthalten.';
                    }
                    if ($unitKey !== '' && $tierUnit === null) { $tierUnit = ['key'=>$unitKey, 'unit'=>$tier['unit'], 'pallet'=>$tier['pallet']]; }
                }
                if ($quantity === 0) { $fullLoadSeen = true; } else { $lastQuantity = $quantity; }
                $priceWord = $generic && $basis === 'FP' ? 'Preis' : 'Sendungspreis';
                $prices = [];
                foreach ($zones as $zone => $column) {
                    $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $cells[$column] ?? '') ?? '');
                    if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger '.$priceWord.'.';
                        $prices[$zone] = null; continue;
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                    if (abs($prices[$zone]) > 99999999.99) { $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': '.$priceWord.' ist zu groß.'; }
                    $priceCount++;
                }
                // Use the established Stückgut/LTL upper-quantity calculation: no division.
                // Nutzerentscheidung 09.11.2026: Palettenpreise (FP) stay prices per load unit.
                foreach ($prices as &$price) {
                    if ($price !== null && $basis !== 'FP' && !$isFrom && !$exact) { $price = FreightMatrixShipmentTierService::total($definition, $price); }
                }
                unset($price);
                // Generic units keep the source notation until the import resolves the catalog unit.
                $label = $generic ? trim(($tier['prefix'] !== '' ? $tier['prefix'].' ' : '').$quantity.' '.$tier['unit']) : $definition['label'];
                // Sendungspreis-Tabelle: „ab N“ automatisch als „je Lademittel“ markieren (Nutzerentscheidung 10.11.2026),
                // außer die Tabelle kennzeichnet „je“ ausdrücklich (Nutzerentscheidung 26.11.2026).
                $perUnitRow = $explicitPerUnit ? $tier['per_unit'] : ($isFrom && $basis === 'VP');
                if ($perUnitRow) { $label = OfferFreightRowLabelService::withPerUnit($label, true); }
                // „x Lademittel“ ab Menge 2: kein Info-Text, wie Mengenzeilen ohne Staffel.
                $info = $perUnitRow ? ($isFrom ? 'Preis je Lademittel ab der angegebenen Menge' : ($tier['prefix'] === 'bis' ? 'Preis je Lademittel bis zur angegebenen Menge' : 'Preis je Lademittel'))
                    : ($exact ? '' : ($isFrom && $basis === 'VP' ? 'Sendungspreis ab der angegebenen Menge' : ($basis === 'FP'
                    ? ($generic ? ($isFrom ? 'Preis je Lademittel ab der angegebenen Menge' : ($tier['prefix'] === 'bis' ? 'Preis je Lademittel bis zur angegebenen Menge' : 'Preis je Lademittel')) : ($isFrom ? 'Preis je Palette ab der angegebenen Menge' : 'Preis je Palette bis zur angegebenen Menge'))
                    : ($quantity === 0 ? 'Komplettladung' : ($definition['price_up_to_quantity'] === '1' ? 'Pauschalpreis bis zur angegebenen Menge' : ($generic ? 'Sendungspreis für ein Lademittel' : 'Sendungspreis für eine Palette'))))));
                $rows[] = [
                    'line'=>$lineNo, 'row_key'=>$label, 'pallet_count'=>$quantity,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>$basis === 'FP' ? 'FP' : 'VP',
                    'label'=>$label, 'weight_from_kg'=>null, 'weight_to_kg'=>null,
                    'info'=>$info,
                    'prices'=>$prices, 'hint'=>FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors),
                ] + ($generic ? ['tier_prefix'=>$tier['prefix']] : []);
                $allowed = [0, ...array_values($zones), ...($hintColumn !== null ? [$hintColumn] : [])];
            } elseif (!$labels && !$rows && in_array(mb_strtolower($first), ['', 'plz', 'plz.'], true)
                && self::postalRow($cells, $zones)) {
                $postalRows[] = array_map(static fn(int $column): string => $cells[$column], array_values($zones));
                $allowed = [0, ...array_values($zones)];
            } elseif ($labels && !$rows && ($labelStart === 0 || $first === '') && !preg_match('/^(?:bis\b|\d|Komplett)/iu', $first)) {
                // Nutzerentscheidung 09.11.2026: further region lines below the
                // first one extend the zone label, joined with a comma.
                $allowed = $labelStart === 1 ? [0] : [];
                foreach ($zones as $zone => $column) {
                    $position = $column - 1 + $labelStart;
                    $allowed[] = $position;
                    $label = FreightMatrixZoneText::label($cells[$position] ?? '');
                    if ($label === '') { continue; }
                    $joined = $labels[$zone] === '' ? $label : $labels[$zone].', '.$label;
                    if (!FreightMatrixZoneText::validLabel($label) || !FreightMatrixZoneText::validLabel($joined)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Regionsbezeichnung fehlt oder ist ungültig (maximal 120 Zeichen).';
                    }
                    $labels[$zone] = $joined;
                }
            } elseif (!$labels && !$postalRows && !$rows && !preg_match('/^(?:bis\b|\d|Komplett)/iu', $first)) {
                // A blank leading cell is optional for the single region row.
                $start = $first === '' || preg_match('/^(?:PLZ|Region(?:en)?)$/iu', $first) ? 1 : 0;
                $labelStart = $start;
                $allowed = $start === 1 ? [0] : [];
                foreach ($zones as $zone => $column) {
                    $position = $column - 1 + $start;
                    $allowed[] = $position;
                    $label = FreightMatrixZoneText::label($cells[$position] ?? '');
                    // Nutzerentscheidung 09.11.2026: unclear PLZ in a region row are free text.
                    if (!FreightMatrixZoneText::validLabel($label)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Regionsbezeichnung fehlt oder ist ungültig (maximal 120 Zeichen).';
                    }
                    $labels[$zone] = $label;
                }
            } else {
                $errors[] = $anyUnit
                    ? 'Zeile '.$lineNo.': Erwartet wird eine Mengenstaffel wie „1 IBC“, „bis 3 IBC“, „ab 6 IBC“ oder „Komplett“.'
                    : 'Zeile '.$lineNo.': Erwartet wird „1 Pal.“, „bis 3 Pal.“ oder „Komplett“ mit Sendungsgesamtpreisen.';
                continue;
            }
            foreach ($cells as $column => $cell) {
                if ($cell !== '' && !in_array($column, $allowed, true)) { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.'; }
            }
        }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        if (!$labels && !$postalRows) { $errors[] = 'Die Regionsbezeichnungen oder PLZ-Bereiche der Zonen fehlen.'; }
        // Nutzerentscheidung 09.11.2026: Palettenpreise (FP) are prices per load unit, also with text zones.
        if (!$rows) { $errors[] = 'Keine Palettenstaffeln erkannt.'; }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>$postalRows ? ['PLZ-Zuordnung aus der Tabelle; „bis“ bezeichnet die Palettenobergrenze. Preise bleiben unverändert; Land und Lademittel kommen aus den Importangaben.'] : ['Textzonen ohne PLZ-Zuordnung; es werden keine Postleitzahlbereiche abgeleitet.', $basis === 'FP'
                ? 'Unveränderte Preise je Lademittel; „bis“ bezeichnet die Mengenobergrenze, „ab“ die Untergrenze. Land und Lademittel kommen aus den Importangaben.'
                : 'Unveränderte Gesamtpreise je Sendung; „bis“ bezeichnet eine Palettenobergrenze, „Komplett“ eine Komplettladung. Land und Lademittel kommen aus den Importangaben.'],
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>$priceCount,
            'raw'=>$input, 'schema'=>$postalRows ? 'pallet_tier_postal_zones' : 'pallet_tier_text_zones', 'uses_selected_matrix_country'=>true, 'price_basis'=>$basis === 'FP' ? 'FP' : 'VP',
            'metadata'=>($postalRows ? ['plz_rows'=>$postalRows] : ['zone_labels'=>$labels]) + ['preis'=>$basis === 'FP' ? 'Palettenpreise' : 'Gesamtpreise je Sendung / Palettenstaffel']
                + ($tierUnit !== null && !$tierUnit['pallet'] ? ['tier_unit'=>$tierUnit['unit']] : []),
        ];
    }
    /** Require complete postal cells; never extract incidental numbers from region names. */
    private static function postalRow(array $cells, array $zones): bool
    {
        foreach ($zones as $column) {
            // Nutzerentscheidung 10.11.2026: „80..“/„10..-12..“ sind PLZ; Zeilenumbruch trennt wie „, “.
            $value = FreightMatrixZoneText::label($cells[$column] ?? '');
            if (!preg_match('/^(?:PLZ\.?\s*)?\d{1,5}x{0,5}\.*(?:\s*[-–—]\s*\d{1,5}x{0,5}\.*)?(?:\s*[,;\/]\s*\d{1,5}x{0,5}\.*(?:\s*[-–—]\s*\d{1,5}x{0,5}\.*)?)*$/iuD', $value)
                || !ZoneModelService::parsePostalCodeCell($value)) { return false; }
        }
        return (bool)$zones;
    }

}
