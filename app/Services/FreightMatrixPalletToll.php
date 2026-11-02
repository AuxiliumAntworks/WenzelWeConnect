<?php
declare(strict_types=1);

namespace App\Services;

/** Two stored price components per palette; the total is always derived in cents. */
final class FreightMatrixPalletToll
{
    public const SCHEMA = 'pallet_toll';
    public const BASIS = 'PALLET_TOLL';
    public const COLUMNS = [1 => 'Fracht', 2 => 'Maut Inl.'];

    /** Persistent identity comes from captured metadata; the original DB enum permits custom. */
    public static function isMatrix(array $matrix): bool
    {
        if (($matrix['tariff_basis'] ?? $matrix['price_basis'] ?? '') === self::BASIS) return true;
        $raw = $matrix['parcel_country_layout'] ?? null;
        if (!is_string($raw) || $raw === '') return false;
        $layout = json_decode($raw, true);
        return is_array($layout) && ($layout['version'] ?? null) === 3
            && ($layout['kind'] ?? null) === self::SCHEMA
            && ($layout['components'] ?? null) === self::COLUMNS
            && ($layout['price_basis'] ?? null) === 'FP';
    }

    public static function cents(string $raw): ?int
    {
        $value = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', trim($raw)) ?? '');
        if (!preg_match('/^(?:\d{1,8}(?:[,.]\d{1,2})?|\d{1,2}(?:[. ]\d{3})+,\d{1,2})$/D', $value)) return null;
        if (str_contains($value, ',')) $value = str_replace(['.', ' ', ','], ['', '', '.'], $value);
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int)$whole * 100 + (int)str_pad($fraction, 2, '0');
        return $cents <= 9999999999 ? $cents : null;
    }

    public static function total(float $freight, float $toll): float
    {
        return ((int)round($freight * 100) + (int)round($toll * 100)) / 100;
    }

    private static function table(array $lines): array
    {
        $table = [];
        foreach ($lines as $index => $line) {
            $cells = array_map(static function (string $cell): string {
                $cell = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', html_entity_decode($cell, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                return preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell;
            }, FreightMatrixImportSelection::cells($line));
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '' && !preg_match('/^:?-+:?$/D', $cell))) continue;
            $table[] = ['line' => $index + 1, 'cells' => $cells];
        }
        if ($table && !array_filter($table, static fn(array $row): bool => count($row['cells']) !== 1)) {
            $table = array_map(static fn(array $rows): array => ['line' => $rows[0]['line'], 'cells' => array_column(array_column($rows, 'cells'), 0)], array_chunk($table, 4));
        }
        return $table;
    }

    public static function matches(array $lines): bool
    {
        $head = implode("\n", array_slice($lines, 0, 30));
        return preg_match('/\bPal\./iu', $head) === 1 && preg_match('/\bMaut\s+Inl\./iu', $head) === 1;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = []; $warnings = []; $rows = [];
        $tooLarge = strlen($input) > 1048576 || count($lines) > 20000;
        $table = $tooLarge ? [] : self::table($lines);
        if ($tooLarge || count($table) > 1001) $errors[] = 'Die Fracht-/Mautmatrix darf höchstens 1.000 Preiszeilen und 1 MiB enthalten.';
        if ($basis !== '' && $basis !== 'FP') $errors[] = 'Für diese Fracht-/Mautmatrix bitte „Palettenpreise“ wählen. Alle Beträge gelten je Palette.';
        if (($table[0]['cells'] ?? []) !== ['Pal.', 'Fracht', 'Maut Inl.', 'Gesamt']) $errors[] = 'Erwartet wird „Pal. | Fracht | Maut Inl. | Gesamt“.';
        $seen = [];
        foreach (array_slice($table, 1, 1000) as $source) {
            $cells = $source['cells']; $line = $source['line'];
            $definition = FreightMatrixShipmentTierService::definition($cells[0] ?? '');
            $isFullLoad = $definition !== null && $definition['pallet_count'] === 0;
            if (count($cells) !== 4 || (!$isFullLoad && !preg_match('/^([1-9]\d{0,3})\s+Pal\.$/uD', $cells[0] ?? '', $match))) {
                $errors[] = 'Zeile '.$line.': Vier Spalten und eine Palettenanzahl wie „1 Pal.“ oder „komplett“ erforderlich.'; continue;
            }
            $quantity = $isFullLoad ? 0 : (int)$match[1];
            $label = $isFullLoad ? $definition['label'] : $quantity.' Pal.';
            if (isset($seen[$quantity])) $errors[] = $label.' kommt mehrfach vor.';
            $seen[$quantity] = true;
            $freight = self::cents($cells[1]); $toll = self::cents($cells[2]); $sourceTotal = self::cents($cells[3]);
            if ($freight === null || $toll === null || $sourceTotal === null || $freight + $toll > 9999999999) {
                $errors[] = 'Zeile '.$line.': Fracht, Maut und Gesamt müssen gültige, nicht negative EUR-Beträge mit höchstens zwei Nachkommastellen sein.'; continue;
            }
            $total = $freight + $toll;
            if ($total !== $sourceTotal) $warnings[] = $label.': Gesamt aus Fracht + Maut berechnet: '.number_format($total / 100, 2, ',', '.').' € statt '.number_format($sourceTotal / 100, 2, ',', '.').' €.';
            $rows[] = ['line'=>$line, 'row_key'=>(string)$quantity, 'pallet_count'=>$quantity,
                'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP', 'label'=>$label,
                'weight_from_kg'=>null, 'weight_to_kg'=>null, 'info'=>'', 'prices'=>[1=>$freight / 100, 2=>$toll / 100], 'total'=>$total / 100];
        }
        if (!$rows) $errors[] = 'Keine vollständigen Fracht-/Mautpreiszeilen erkannt.';
        return ['ok'=>!$errors, 'errors'=>$errors, 'warnings'=>$warnings, 'schema'=>self::SCHEMA, 'country_code'=>'',
            'zone_numbers'=>[1,2], 'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>count($rows)*2,
            'raw'=>$input, 'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'price_basis'=>'FP',
            'metadata'=>['component_labels'=>self::COLUMNS, 'lm'=>'Palette', 'preis'=>'Fracht und Maut je Palette; Gesamt = Fracht + Maut']];
    }

    public static function recognized(string $source, string $basis): ?array
    {
        $lines = FreightMatrixParser::splitLines($source);
        if (!self::matches($lines)) return null;
        $preview = self::validate($source, $lines, $basis);
        if (!$preview['ok']) throw new \RuntimeException(implode(' ', $preview['errors']), 422);
        return ['canonical'=>$source, 'preview'=>$preview, 'mapping'=>['matrix_type'=>self::SCHEMA,'zones'=>[],'tiers'=>[]], 'price_contract_version'=>2];
    }

    /** Uses only saved components. No global tariff lookup or persisted duplicate total. */
    public static function group(array $group): array
    {
        if (!self::isMatrix($group)) return $group;
        $group['tariff_basis'] = self::BASIS;
        $keys = [];
        foreach ($group['zones'] as $key => $zone) {
            if ($key === 'component_total') continue;
            $label = $zone['label'] ?? '';
            $component = array_search($label, self::COLUMNS, true);
            if ($component === false || isset($keys[$component])) throw new \DomainException('Unvollständige Fracht-/Mautspalten.');
            $keys[$component] = $key;
        }
        if (count($keys) !== 2) throw new \DomainException('Fracht und Maut müssen beide gespeichert sein.');
        $group['zones'] = [$keys[1]=>$group['zones'][$keys[1]], $keys[2]=>$group['zones'][$keys[2]], 'component_total'=>['id'=>0,'label'=>'Gesamt','plz'=>'','sort'=>30]];
        foreach ($group['rows'] as $rowId => $row) {
            $a = $group['cells'][$rowId][$keys[1]] ?? null; $b = $group['cells'][$rowId][$keys[2]] ?? null;
            if (!isset($a['price'], $b['price']) || !is_numeric($a['price']) || !is_numeric($b['price']) || ($a['currency'] ?? 'EUR') !== ($b['currency'] ?? 'EUR')) throw new \DomainException('Unvollständige Fracht-/Mautpreise.');
            $group['cells'][$rowId]['component_total'] = ['price'=>self::total((float)$a['price'], (float)$b['price']), 'currency'=>$a['currency'] ?? 'EUR'];
        }
        $group['first_column_label'] = isset($group['loading_unit_legend']) ? 'Lademittel' : 'Pal.';
        return $group;
    }
}
