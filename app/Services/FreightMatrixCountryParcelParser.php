<?php
declare(strict_types=1);
namespace App\Services;

/** Country rows, weight columns and an optional, separately identified collection tariff. */
final class FreightMatrixCountryParcelParser
{
    private const WEIGHT_HEADER = '/^(?:bis\s+)?(\d+(?:[,.]\d{1,3})?)\s*kg$/iu';

    public static function matches(array $lines): bool
    {
        foreach ($lines as $line) {
            $cells = FreightMatrixImportSelection::cells($line);
            if (preg_match('/^bis\s+\d+(?:[,.]\d+)?\s*kg$/iu', $cells[1] ?? '')) return true;
            if (self::isPlainWeightHeader($cells)) return true;
        }
        return false;
    }

    /**
     * Nutzerentscheidung 09.11.2026: „5 kg“ without „bis“ is the upper limit.
     * Only a header row with an empty first cell and nothing but weights is
     * accepted, so data rows such as „1/2 Pal. | 100 kg | 10,36“ stay with
     * their own parsers.
     */
    private static function isPlainWeightHeader(array $cells): bool
    {
        while ($cells && end($cells) === '') array_pop($cells);
        if (($cells[0] ?? null) !== '' || count($cells) < 3) return false;
        foreach (array_slice($cells, 1) as $cell) {
            if (!preg_match(self::WEIGHT_HEADER, $cell)) return false;
        }
        return true;
    }

    public static function countryCode(string $name): ?string
    {
        $name = mb_strtolower(trim(preg_replace('/\*{2}$/u', '', $name) ?? $name));
        // Source labels such as „Belgien (Belgien)“: the parenthesised name may
        // not point to another country than the leading name.
        if (preg_match('/^(.+?)\s*\(([^()]+)\)$/u', $name, $parts)) {
            $outer = self::countryCode($parts[1]);
            $inner = self::countryCode($parts[2]);
            return $outer !== null && ($inner === null || $inner === $outer) ? $outer : null;
        }
        // Nutzerentscheidung 09.11.2026: „England“ is stored as GB.
        $aliases = ['bosnien'=>'BA', 'lichtenstein'=>'LI', 'großbritanien'=>'GB', 'großbritannien'=>'GB', 'england'=>'GB'];
        if (isset($aliases[$name])) return $aliases[$name];
        foreach (\App\Support\CountryNormalizer::definitions() as $code => $labels) {
            foreach ($labels as $label) {
                if ($name === mb_strtolower($label)) return $code;
            }
        }
        foreach (ShippingnetAddressFormatService::COUNTRY_NAMES as $code => $label) {
            if ($name === strtolower($code) || $name === mb_strtolower($label)) return $code;
        }
        return null;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = $rows = $columns = $countries = [];
        $returnColumn = null;
        $header = false;
        $priceCount = 0;
        if (strlen($input) > 1048576 || count($lines) > 300) $errors[] = 'Die Paket-Ländertabelle ist zu groß.';
        if ($basis !== '' && $basis !== 'PP') $errors[] = 'Für diese Tabelle bitte die Preisbasis „Paketpreise“ auswählen.';
        foreach (array_slice($lines, 0, 300) as $index => $line) {
            $cells = FreightMatrixImportSelection::cells($line);
            while ($cells && end($cells) === '') array_pop($cells);
            if (!$cells || !array_filter($cells, static fn($c) => $c !== '' && !preg_match('/^:?-+:?$/D', $c))) continue;
            if (count($cells) === 1 && preg_match('/^\*\*\s*(?:>|[:–-])?\s*Inselzuschlag\s*\(PLZ-Liste auf Anfrage\)\.?$/iuD', $cells[0])) continue;
            if (!$header) {
                foreach ($cells as $column => $cell) {
                    if (mb_strtolower($cell) === 'rückholer') {
                        if ($returnColumn !== null || $column < 1) $errors[] = 'Rückholer muss genau einer eigenen Preisspalte zugeordnet sein.';
                        $returnColumn = $column;
                    }
                }
                if (!preg_match('/^bis\b/iu', $cells[1] ?? '') && !self::isPlainWeightHeader($cells)) continue;
                $header = true;
                $last = 0.0;
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if (!preg_match(self::WEIGHT_HEADER, $cell, $m)) {
                        $errors[] = 'Ungültige Gewichtsüberschrift in Spalte '.($column + 1).'.'; continue;
                    }
                    $weight = (float)str_replace(',', '.', $m[1]);
                    $kind = $column === $returnColumn ? 'collection' : 'shipping';
                    if ($weight <= 0 || $weight > 999999999.999 || ($kind === 'shipping' && $weight <= $last)) $errors[] = 'Versand-Gewichtsgrenzen müssen positiv, eindeutig und aufsteigend sein.';
                    if ($kind === 'shipping') $last = $weight;
                    $label = FreightMatrixCatalogService::weightTierLabel(null, $weight);
                    $columns[$column] = ['kind'=>$kind, 'weight_to_kg'=>$weight, 'label'=>($kind === 'collection' ? 'Rückholer · ' : '').$label];
                }
                // Nutzerentscheidung 09.11.2026: the Rückholer column is optional, but if present it is the last column.
                if (count($columns) < 2 || count($columns) > 20 || ($returnColumn !== null && $returnColumn !== count($columns))) $errors[] = 'Erwartet werden mindestens zwei Gewichtsspalten; eine gesondert bezeichnete Rückholer-Spalte steht gegebenenfalls zuletzt.';
                continue;
            }
            $sourceName = trim($cells[0] ?? '');
            $code = self::countryCode($sourceName);
            if ($code === null) { $errors[] = 'Zeile '.($index + 1).': Unbekanntes Land „'.$sourceName.'“.'; continue; }
            if (isset($countries[$code])) { $errors[] = 'Land '.$code.' kommt mehrfach vor.'; continue; }
            if (count($cells) !== count($columns) + 1) $errors[] = 'Zeile '.($index + 1).': Jede Versand- und Rückholerspalte benötigt einen Preis oder „–“.';
            $island = str_ends_with($sourceName, '**');
            $label = CountryDisplayService::name($code).($island ? '**' : '');
            $countries[$code] = ['code'=>$code, 'label'=>$label, 'source_label'=>$sourceName, 'island_surcharge'=>$island];
            $prices = [];
            foreach ($columns as $column => $_definition) {
                $raw = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $cells[$column] ?? '') ?? '');
                if (in_array($raw, ['-', '–', '—'], true)) { $prices[$column] = null; continue; }
                if (!preg_match('/^(?:\d+(?:[,.]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/D', $raw)) {
                    $errors[] = 'Zeile '.($index + 1).', Spalte '.($column + 1).': Fehlender oder ungültiger Paketpreis.';
                    $prices[$column] = null; continue;
                }
                if (!str_contains($raw, ',') && preg_match('/^\d{1,3}(?:[. ]\d{3})+$/D', $raw)) $raw = str_replace(['.', ' '], '', $raw);
                $price = FreightMatrixParser::parsePrice($raw);
                if ($price === null || $price > 9999999999.99) $errors[] = 'Paketpreis außerhalb des zulässigen Bereichs.';
                $prices[$column] = $price;
                $priceCount++;
            }
            if (!array_filter($prices, static fn($price) => $price !== null)) $errors[] = 'Zeile '.($index + 1).': Das Land enthält keinen verfügbaren Tarif; bitte separat als Hinweis führen.';
            $rows[] = ['line'=>$index+1, 'row_key'=>$code, 'country_code'=>$code, 'pallet_count'=>1,
                'label'=>$label, 'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                'weight_from_kg'=>null, 'weight_to_kg'=>null, 'info'=>$island ? '** Inselzuschlag (PLZ-Liste auf Anfrage)' : '', 'prices'=>$prices];
        }
        if (!$header || !$columns || !$rows) $errors[] = 'Keine vollständige Paket-Ländertabelle erkannt.';
        $layout = ['version'=>1, 'columns'=>$columns, 'countries'=>$countries];
        return ['ok'=>!$errors, 'errors'=>array_values(array_unique($errors)), 'warnings'=>[],
            'schema'=>'parcel_country_weights', 'country_code'=>'', 'zone_numbers'=>array_keys($columns),
            'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>$priceCount, 'raw'=>$input,
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'price_basis'=>'PP',
            'metadata'=>['preis'=>'Paketpreise je Paket', 'is_parcel_shipping'=>1, 'parcel_country_layout'=>$layout]];
    }
}
