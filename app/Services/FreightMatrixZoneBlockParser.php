<?php
declare(strict_types=1);

namespace App\Services;

/** Horizontal pallet/price pairs per zone, normalized to the existing matrix contract. */
final class FreightMatrixZoneBlockParser
{
    public static function validate(string $input, array $lines, string $delimiter, string $priceBasis = ''): array
    {
        $errors = $warnings = $blocks = $metadata = $postalDescending = [];
        $country = '';
        $cells = array_map(static fn(string $line): array => FreightMatrixParser::splitCells($line, $delimiter), $lines);
        $cells = array_values(array_filter($cells, static fn(array $row): bool => (bool)array_filter($row, static fn(string $value): bool => $value !== '')));
        for ($i = 0; $i < count($cells); $i++) {
            $row = $cells[$i];
            $label = (string)($row[0] ?? '');
            if (mb_strtolower($label) === 'land' && !$blocks) {
                $country = strtoupper(trim((string)($row[1] ?? '')));
                if (!preg_match('/^[A-Z]{2}$/', $country)) { $errors[] = 'Ungültiges Land in der Metazeile.'; }
                continue;
            }
            if (!preg_match('/^Zone\s+(\d+)\s*:\s*$/iu', $label, $match)) {
                $errors[] = 'Zonenblock: Unerwartete Zeile „'.$label.'“.';
                continue;
            }
            $zone = (int)$match[1];
            $postal = trim(implode(' ', array_filter(array_slice($row, 1), static fn(string $value): bool => $value !== '')));
            // Nutzerentscheidung 09.11.2026: an unclear PLZ list is free text (checked after the loop).
            if ($zone < 1 || $postal === '') {
                $errors[] = $label.' Zonennummer oder PLZ-Liste ist ungültig.';
            } elseif (FreightMatrixZoneText::isPostal($postal) && FreightMatrixZoneText::hasDescendingRange($postal)) {
                $postalDescending[] = $label.' PLZ-Bereich ist absteigend.';
            }
            $counts = $cells[$i + 1] ?? [];
            $prices = $cells[$i + 2] ?? [];
            if (!preg_match('/^Palettenanzahl\b/iu', (string)($counts[0] ?? ''))
                || !preg_match('/^Frachtpreis\s*:\s*$/iu', (string)($prices[0] ?? ''))) {
                $errors[] = $label.' Erwartet werden Palettenanzahl und Frachtpreis direkt unter der Zone.';
                continue;
            }
            $i += 2;
            $values = [];
            for ($column = 1; $column < max(count($counts), count($prices)); $column++) {
                $count = trim((string)($counts[$column] ?? ''));
                $rawPrice = trim((string)($prices[$column] ?? ''));
                if ($count === '' && $rawPrice === '') { continue; }
                if (!preg_match('/^[1-9]\d*$/', $count)) {
                    $errors[] = $label.' Ungültige oder fehlende Palettenanzahl in Spalte '.($column + 1).'.';
                    continue;
                }
                $pallets = (int)$count;
                if (array_key_exists($pallets, $values)) {
                    $errors[] = $label.' Palettenanzahl '.$pallets.' ist doppelt vorhanden.';
                }
                $numericPrice = trim(str_replace(['€', 'EUR', "\xc2\xa0", "\xe2\x80\xaf"], ['', '', ' ', ' '], $rawPrice));
                if (!preg_match('/^-?(?:\d+(?:[.,]\d+)?|\d{1,3}(?:[. ]\d{3})+(?:,\d+)?)$/', $numericPrice)) {
                    $errors[] = $label.' Fehlender oder ungültiger Frachtpreis für '.$pallets.' Paletten.';
                    $values[$pallets] = null;
                    continue;
                }
                // Preserve source values for every import; price conversion is an explicit separate action.
                $values[$pallets] = round((float)FreightMatrixParser::parsePrice($rawPrice), 2);
            }
            if (!$values) { $errors[] = $label.' Keine Palettenpreise erkannt.'; }
            ksort($values, SORT_NUMERIC);
            $blocks[] = ['zone'=>$zone, 'postal'=>$postal, 'values'=>$values, 'line'=>$i + 1];
            if (preg_match('/max\s*([\d.,]+)\s*kg\s+Gewicht\s+pro\s+PAL/iu', (string)$counts[0], $weight)) {
                $weightLabel = $weight[1].' kg pro Palette';
                if (isset($metadata['gewicht']) && $metadata['gewicht'] !== $weightLabel) {
                    $errors[] = 'Die Zonenblöcke enthalten unterschiedliche Gewichtsgrenzen pro Palette.';
                }
                $metadata['gewicht'] = $weightLabel;
            }
        }

        // Confirmed source correction (07.10.2026), deliberately limited to this
        // eight-block PLZ structure; other duplicate zones remain errors.
        if (array_column($blocks, 'zone') === [1,2,3,4,5,6,7,7]
            && ZoneModelService::parsePostalCodeCell($blocks[6]['postal']) === ZoneModelService::parsePostalCodeCell('60-66')
            && ZoneModelService::parsePostalCodeCell($blocks[7]['postal']) === ZoneModelService::parsePostalCodeCell('67-69')) {
            $blocks[7]['zone'] = 8;
            $warnings[] = 'Der letzte Block für PLZ 67–69 wird wie vereinbart als Zone 8 importiert (in der Vorlage nochmals Zone 7).';
        }
        $zones = [];
        $plz = [];
        $rows = [];
        $priceCount = 0;
        $expectedCounts = array_keys($blocks[0]['values'] ?? []);
        foreach ($blocks as $block) {
            $zone = $block['zone'];
            if (in_array($zone, $zones, true)) {
                $errors[] = 'Zone '.$zone.' ist mehrfach vorhanden. Bitte die Zonennummern eindeutig angeben.';
                continue;
            }
            $zones[] = $zone;
            $plz[] = $block['postal'];
            if (array_keys($block['values']) !== $expectedCounts) {
                $errors[] = 'Zone '.$zone.': Die Palettenstaffeln stimmen nicht mit dem ersten Block überein.';
            }
            foreach ($block['values'] as $pallets => $price) {
                $rows[$pallets] ??= [
                    'line'=>$block['line'], 'row_key'=>(string)$pallets, 'pallet_count'=>$pallets,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>$priceBasis ?: 'VP',
                    'label'=>FreightMatrixCatalogService::priceRowLabel($pallets, 'Lademittel'),
                    'weight_from_kg'=>null, 'weight_to_kg'=>null, 'info'=>'', 'prices'=>[],
                ];
                $rows[$pallets]['prices'][$zone] = $price;
                if ($price !== null) { $priceCount++; }
            }
        }
        ksort($rows, SORT_NUMERIC);
        if (!$rows) { $errors[] = 'Keine Preiszeilen erkannt.'; }
        if ($country === '') { $warnings[] = 'Land ist nicht in der Tabelle enthalten und wird aus den Importangaben übernommen.'; }
        $labels = FreightMatrixZoneText::labels([$plz], $zones, $errors);
        if ($labels === null) { array_push($errors, ...$postalDescending); }
        $metadata['plz_rows'] = [$plz];
        $metadata['preis'] = $priceBasis === 'FP' ? 'Palettenpreise; unverändert' : 'Sendungspreise; unverändert je Sendung';
        if ($country !== '') { $metadata['land'] = $country; }
        $result = [
            'ok'=>!$errors, 'errors'=>$errors, 'warnings'=>$warnings, 'delimiter'=>$delimiter,
            'country_code'=>$country, 'zone_numbers'=>$zones, 'rows'=>array_values($rows),
            'row_count'=>count($rows), 'price_count'=>$priceCount, 'raw'=>$input,
            'metadata'=>$metadata, 'schema'=>'zone_blocks',
        ];
        return $labels === null ? $result : FreightMatrixZoneText::apply($result, $labels);
    }
}
