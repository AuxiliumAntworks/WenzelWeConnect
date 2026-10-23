<?php
declare(strict_types=1);

namespace App\Services;

/** Country-wide single-unit tariffs; the original bundle schema stays compatible. */
final class FreightMatrixBundleParser
{
    public const SCHEMA = 'bundle_country';
    public const PARCEL_SCHEMA = 'parcel_country_unit';
    public const SCHEMAS = [self::SCHEMA, self::PARCEL_SCHEMA];

    private static function table(array $lines): array
    {
        $table = [];
        $title = null;
        foreach ($lines as $index => $line) {
            $cells = array_map(static function (string $cell): string {
                $cell = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', html_entity_decode($cell, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                return preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell;
            }, FreightMatrixImportSelection::cells($line));
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '' && !preg_match('/^:?-+:?$/D', $cell))) { continue; }
            while (count($cells) > 1 && end($cells) === '') { array_pop($cells); }
            $table[] = ['line'=>$index + 1, 'cells'=>$cells];
        }
        $heading = $table[0]['cells'][0] ?? '';
        $parcelTitle = preg_match('/^Tarif für Pakete(?:\s+\d+(?:[,.]\d+)?\s*[x×]\s*\d+(?:[,.]\d+)?\s*[x×]\s*\d+(?:[,.]\d+)?\s*cm\s*[-–—]\s*\d+(?:[,.]\d+)?\s*kg)?$/iuD', $heading) === 1;
        if ((preg_match('/^Tarif für Bunde Inland$/iuD', $heading) || $parcelTitle) && count($table[0]['cells']) === 1) {
            $title = ['text'=>$heading, 'parcel'=>$parcelTitle];
            array_shift($table);
        }
        // The chat clipboard may contain one cell per line, with empty Markdown tables.
        if (count($table) === 4 && !array_filter($table, static fn(array $row): bool => count($row['cells']) !== 1)) {
            $table = [
                ['line'=>$table[0]['line'], 'cells'=>[$table[0]['cells'][0], $table[1]['cells'][0]]],
                ['line'=>$table[2]['line'], 'cells'=>[$table[2]['cells'][0], $table[3]['cells'][0]]],
            ];
        }
        if ($title !== null && $table) { $table[0]['source_title'] = $title; }
        return $table;
    }

    public static function matches(array $lines): bool
    {
        // Do not parse every unrelated matrix twice.
        if (!preg_match('/pro\s+(?:Bund|Paket)\b/iu', implode("\n", array_slice($lines, 0, 30)))) { return false; }
        $table = self::table(array_slice($lines, 0, 30));
        return preg_match('/^Anzahl$/iuD', $table[0]['cells'][0] ?? '') === 1;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = [];
        if (strlen($input) > 1048576 || count($lines) > 30) { $errors[] = 'Die Stückpreismatrix ist zu groß.'; }
        $table = self::table(array_slice($lines, 0, 30));
        $head = $table[0]['cells'] ?? [];
        $data = $table[1]['cells'] ?? [];
        $isParcel = preg_match('/^pro Paket$/iuD', $data[0] ?? '') === 1;
        $title = $table[0]['source_title'] ?? null;
        if ($title !== null && $title['parcel'] !== $isParcel) {
            $errors[] = 'Überschrift und Preiseinheit widersprechen sich.';
        }
        $unit = $isParcel ? 'Paket' : 'Bund';
        $expectedBasis = $isParcel ? 'PP' : 'FP';
        if ($basis !== '' && $basis !== $expectedBasis) {
            $errors[] = $isParcel
                ? 'Für den Tarif pro Paket bitte die Preisbasis „Paketpreise“ und das Lademittel Paket auswählen.'
                : 'Für den Tarif pro Bund bitte die Stückpreisbasis „Palettenpreise“ und das Lademittel Bund auswählen.';
        }
        if (count($table) !== 2 || count($head) !== 2 || count($data) !== 2
            || !preg_match('/^Anzahl$/iuD', $head[0] ?? '')
            || !preg_match('/^komplett Österreich$/iuD', $head[1] ?? '')
            || !preg_match('/^pro (?:Bund|Paket)$/iuD', $data[0] ?? '')) {
            $errors[] = 'Erwartet wird „Anzahl | komplett Österreich“ mit genau einer Preiszeile „pro Bund“ oder „pro Paket“.';
        }
        $raw = preg_replace('/\s+Preis$/iuD', '', $data[1] ?? '') ?? '';
        $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $raw) ?? '');
        $price = null;
        if (!preg_match('/^(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+,\d{1,2})$/D', $numeric)) {
            $errors[] = 'Ungültiger Stückpreis. Nur den Betrag einfügen; zusätzliche Bedingungen separat manuell ergänzen.';
        } else {
            $price = FreightMatrixParser::parsePrice(str_replace(' ', '', $numeric));
            if ($price === null || $price > 99999999.99) { $errors[] = 'Stückpreis außerhalb des zulässigen Bereichs.'; }
        }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>$isParcel && $title !== null && preg_match('/\d/', $title['text'])
                ? ['Maße und Gewicht aus der Überschrift werden nicht übernommen; maßgeblich sind die Angaben in den Frachtfeldern.'] : [],
            'schema'=>$isParcel ? self::PARCEL_SCHEMA : self::SCHEMA, 'country_code'=>'AT', 'zone_numbers'=>[1],
            'rows'=>[[
                'line'=>$table[1]['line'] ?? 0, 'row_key'=>'1', 'pallet_count'=>1,
                'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                'label'=>'pro '.$unit, 'weight_from_kg'=>null, 'weight_to_kg'=>null,
                'info'=>'', 'prices'=>[1=>$price],
            ]],
            'row_count'=>1, 'price_count'=>$price === null ? 0 : 1,
            'raw'=>$input, 'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'price_basis'=>$expectedBasis,
            'metadata'=>['zone_labels'=>[1=>'komplett Österreich'], 'lm'=>$unit, 'preis'=>'Preis je '.$unit],
        ];
    }

    public static function assertMatrix(array $set, string $schema = self::SCHEMA): void
    {
        $names = array_map(static fn($value): string => mb_strtolower(trim((string)$value)), [
            $set['pallet_type_code'] ?? '', $set['pallet_type_name'] ?? '',
            $set['loading_equipment_code'] ?? '', $set['loading_equipment_name'] ?? '',
        ]);
        $isParcel = $schema === self::PARCEL_SCHEMA;
        if (!array_intersect($isParcel ? ['paket', 'pakete', 'pk'] : ['bund', 'bunde', 'bünde'], $names)) {
            throw new \RuntimeException($isParcel ? 'Für den Tarif pro Paket bitte das Lademittel Paket wählen.' : 'Für den Tarif pro Bund bitte das Lademittel Bund wählen.');
        }
        if (strtoupper(trim((string)($set['country_code'] ?? ''))) !== 'AT') {
            throw new \RuntimeException('Der Tarif „komplett Österreich“ benötigt eine Matrix für Österreich.');
        }
    }
}
