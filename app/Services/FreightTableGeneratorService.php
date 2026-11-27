<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Generator leerer Frachttabellen (Nutzerauftrag 25.11.2026, _manual/frachttabelle-generator.md).
 *
 * Erzeugt die Struktur einer importfähigen Frachtmatrix (Zonen, Zonenangaben, Preiszeilen) passend zum
 * Matrix-Import im Angebot (FreightMatrixRowRule / FreightMatrixWeightParser / FreightMatrixLayoutImport).
 * Über der Tabelle steht der Angabenblock mit der Kennung {@see MARKER}; der Import belegt daraus das
 * Formular vor und entfernt den Block vor dem Parsen ({@see FreightTableHeaderBlock}).
 */
final class FreightTableGeneratorService
{
    public const MARKER = 'WeConnect-Frachttabelle';
    public const MAX_ZONES = 30;
    public const MAX_ROWS = 50;
    public const MAX_ZONE_ROWS = 10;
    public const PRICE_BASES = [
        'FP' => 'Palettenpreise (FP)',
        'VP' => 'Sendungspreise (VP)',
        'PP' => 'Paketpreise (PP)',
        'GW' => 'Gewichtsabhängige Frachtmatrix (GW)',
    ];
    public const ZONE_KINDS = ['postal' => 'PLZ', 'text' => 'Freitext (Regionen, Orte)', 'none' => 'Keine Zonenangaben'];
    /** Zeilenform je Mengenzeile (Nutzerentscheidung 26.11.2026: „ab“/„bis“ in jeder Zeile). */
    public const QUANTITY_FORMS = ['exact' => 'x', 'from' => 'ab', 'upto' => 'bis'];
    public const MAX_QUANTITY = 99999;
    public const ADDITIONAL_WEIGHT_LABEL = 'je weitere 100 kg';

    /** Standardwerte einer neuen Tabelle. @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'price_basis' => 'GW', 'load_unit_code' => '', 'weight_from' => '', 'weight_to' => '', 'height_cm' => '',
            'zones' => 5, 'zone_kind' => 'postal', 'zone_rows' => 1,
            'row_count' => 10, 'weight_start' => 100, 'weight_step' => 100, 'additional_weight' => false,
            'quantity_start' => 1, 'quantity_step' => 1, 'quantity_rows' => self::quantityRowsFrom(1, 1, 10),
            'hint_column' => false,
        ];
    }

    /**
     * Prüft und normalisiert Formulareingaben. Fehler je Feld (Feldname => Meldung), keine stillen Korrekturen.
     * @param array<string,mixed> $input
     * @param array<string,array{code:string,name:string,short_label:string}> $loadUnits aktive Lademittel nach Code
     * @return array{settings:array<string,mixed>,errors:array<string,string>}
     */
    public static function normalize(array $input, array $loadUnits): array
    {
        $errors = [];
        $settings = self::defaults();
        $basis = strtoupper(trim((string)($input['price_basis'] ?? '')));
        if (!isset(self::PRICE_BASES[$basis])) { $errors['price_basis'] = 'Bitte die Preisart wählen.'; } else { $settings['price_basis'] = $basis; }
        $unit = strtoupper(trim((string)($input['load_unit_code'] ?? '')));
        if ($unit === '' || !isset($loadUnits[$unit])) { $errors['load_unit_code'] = 'Bitte ein Lademittel wählen.'; } else { $settings['load_unit_code'] = $unit; }
        foreach (['weight_from' => 'Gewicht von', 'weight_to' => 'Gewicht bis', 'height_cm' => 'Höhe'] as $key => $label) {
            $raw = trim((string)($input[$key] ?? ''));
            if ($raw === '') { $settings[$key] = ''; continue; }
            $number = self::decimal($raw);
            if ($number === null || $number < 0 || $number > 1000000) { $errors[$key] = $label.' muss eine Zahl ab 0 sein.'; continue; }
            $settings[$key] = $number;
        }
        if (!isset($errors['weight_from'], $errors['weight_to']) && $settings['weight_from'] !== '' && $settings['weight_to'] !== '' && $settings['weight_to'] < $settings['weight_from']) {
            $errors['weight_to'] = 'Gewicht bis muss mindestens Gewicht von sein.';
        }
        $settings['zones'] = self::integer($input['zones'] ?? null, 1, self::MAX_ZONES, 'zones', 'Anzahl Zonen', $errors);
        $kind = (string)($input['zone_kind'] ?? '');
        if (!isset(self::ZONE_KINDS[$kind])) { $errors['zone_kind'] = 'Bitte die Zonenangaben wählen.'; } else { $settings['zone_kind'] = $kind; }
        $settings['zone_rows'] = $settings['zone_kind'] === 'none' ? 1 : self::integer($input['zone_rows'] ?? null, 1, self::MAX_ZONE_ROWS, 'zone_rows', 'Zeilen Zonenangaben', $errors);
        $settings['row_count'] = self::integer($input['row_count'] ?? null, 1, self::MAX_ROWS, 'row_count', 'Anzahl Zeilen', $errors);
        $settings['hint_column'] = !empty($input['hint_column']);
        if (in_array($settings['price_basis'], ['GW', 'PP'], true)) {
            foreach (['weight_start' => 'Erste Gewichtsstufe', 'weight_step' => 'Schrittweite'] as $key => $label) {
                $number = self::decimal(trim((string)($input[$key] ?? '')));
                if ($number === null || $number <= 0 || $number > 100000) { $errors[$key] = $label.' muss eine Zahl größer 0 sein.'; } else { $settings[$key] = $number; }
            }
            $settings['additional_weight'] = $settings['price_basis'] === 'GW' && !empty($input['additional_weight']);
            // Wie der Matrix-Import: Gewichts-/Paketmatrizen ohne Zonenangaben übernehmen keine Hinweisspalte.
            if ($settings['zone_kind'] === 'none' && $settings['hint_column']) { $errors['hint_column'] = 'Die Hinweisspalte wird bei Gewichts- und Paketpreisen nur mit PLZ- oder Freitext-Zonenangaben importiert.'; }
        } else {
            $settings['quantity_start'] = self::integer($input['quantity_start'] ?? null, 1, 1000, 'quantity_start', 'Startmenge', $errors);
            $settings['quantity_step'] = self::integer($input['quantity_step'] ?? null, 1, 1000, 'quantity_step', 'Schrittweite', $errors);
            $raw = $input['quantity_rows'] ?? null;
            if (!is_array($raw) || $raw === []) {
                // Ohne Zeilenliste (ältere Vorlagen, Formular ohne JavaScript): aus Startmenge/Schrittweite/Anzahl erzeugen;
                // frühere Einheitsform („bis x“) und Schlusszeile „ab“ werden übernommen.
                $raw = self::quantityRowsFrom($settings['quantity_start'], $settings['quantity_step'], $settings['row_count'], (string)($input['quantity_form'] ?? '') === 'upto' ? 'upto' : 'exact', !empty($input['final_from_row']));
            }
            $settings['quantity_rows'] = self::normalizeQuantityRows($raw, $settings['zone_kind'], $errors);
            $settings['row_count'] = count($settings['quantity_rows']);
        }
        if (!$errors && $settings['row_count'] + ($settings['additional_weight'] ? 1 : 0) > self::MAX_ROWS) {
            $errors['row_count'] = 'Mit Schlusszeile höchstens '.self::MAX_ROWS.' Zeilen.';
        }
        return ['settings' => $settings, 'errors' => $errors];
    }

    /**
     * Tabellenstruktur für Excel und Vorschau.
     * @param array<string,mixed> $settings normalisierte Einstellungen
     * @param array{code:string,name:string,short_label:string} $loadUnit
     * @return array{info:list<array{0:string,1:string}>,zones:list<string>,zone_label:string,zone_rows:int,rows:list<string>,hint:bool}
     */
    public static function structure(array $settings, array $loadUnit, string $noteText = ''): array
    {
        $basis = (string)$settings['price_basis'];
        $zones = [];
        for ($i = 1; $i <= (int)$settings['zones']; $i++) { $zones[] = 'Zone '.$i; }
        $rows = [];
        if (in_array($basis, ['GW', 'PP'], true)) {
            for ($i = 0; $i < (int)$settings['row_count']; $i++) {
                $rows[] = 'bis '.self::formatNumber((float)$settings['weight_start'] + $i * (float)$settings['weight_step']).' kg';
            }
            if (!empty($settings['additional_weight'])) { $rows[] = self::ADDITIONAL_WEIGHT_LABEL; }
        } else {
            $unit = self::unitLabel($loadUnit);
            foreach ((array)$settings['quantity_rows'] as $row) { $rows[] = self::quantityLabel($row, $unit); }
        }
        $weight = self::weightRange($settings['weight_from'], $settings['weight_to']);
        $info = [
            ['Preisart', self::PRICE_BASES[$basis]],
            ['Lademittel', trim((string)$loadUnit['name']).' ('.$loadUnit['code'].')'],
            ['Gewicht von/bis', $weight],
            ['Höhe', $settings['height_cm'] === '' ? '—' : self::formatNumber((float)$settings['height_cm']).' cm'],
            ['Notiz', $noteText !== '' ? $noteText : '—'],
        ];
        return [
            'info' => $info,
            'zones' => $zones,
            'zone_label' => $settings['zone_kind'] === 'postal' ? 'PLZ' : 'Region',
            'zone_rows' => $settings['zone_kind'] === 'none' ? 0 : (int)$settings['zone_rows'],
            'rows' => $rows,
            'hint' => !empty($settings['hint_column']),
            // Nutzerentscheidung 26.11.2026: Mengenbezeichnungen (Spalte A) in Excel bearbeitbar, Gewichtsstufen nicht.
            'label_editable' => !in_array($basis, ['GW', 'PP'], true),
        ];
    }

    /** Bezeichnung einer Mengenzeile wie im Import: „N X“, „bis N X“, „ab N X“, „ab N X je X“. */
    public static function quantityLabel(array $row, string $unit): string
    {
        $prefix = match ((string)($row['form'] ?? 'exact')) { 'from' => 'ab ', 'upto' => 'bis ', default => '' };
        $label = $prefix.(int)($row['quantity'] ?? 0).' '.$unit;
        return ($row['form'] ?? '') === 'from' && !empty($row['per_unit']) ? $label.' je '.$unit : $label;
    }

    /** Vorbelegung der Zeilenliste. @return list<array{form:string,quantity:int,per_unit:bool}> */
    public static function quantityRowsFrom(int $start, int $step, int $count, string $form = 'exact', bool $finalFrom = false): array
    {
        $rows = [];
        $quantity = $start;
        for ($i = 0; $i < max(1, min(self::MAX_ROWS, $count)); $i++) {
            $quantity = $start + $i * max(1, $step);
            $rows[] = ['form' => $form, 'quantity' => $quantity, 'per_unit' => false];
        }
        if ($finalFrom && count($rows) < self::MAX_ROWS) { $rows[] = ['form' => 'from', 'quantity' => $quantity + 1, 'per_unit' => false]; }
        return $rows;
    }

    /**
     * Prüft die Zeilenliste: 1–50 Zeilen, Form x/ab/bis, Menge 1–99999 streng aufsteigend (wie der Import),
     * „je Lademittel“ nur bei „ab“. Fehler am Feld: quantity_rows.<i>.form / quantity_rows.<i>.quantity.
     * @param array<string,string> $errors
     * @return list<array{form:string,quantity:int,per_unit:bool}>
     */
    public static function normalizeQuantityRows(array $raw, string $zoneKind, array &$errors): array
    {
        $rows = [];
        $last = 0;
        foreach (array_values($raw) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $form = (string)($row['form'] ?? '');
            if (!isset(self::QUANTITY_FORMS[$form])) { $errors['quantity_rows.'.$i.'.form'] = 'Bitte die Form wählen.'; $form = 'exact'; }
            $text = trim((string)($row['quantity'] ?? ''));
            $quantity = preg_match('/^\d{1,5}$/D', $text) === 1 ? (int)$text : 0;
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) { $errors['quantity_rows.'.$i.'.quantity'] = 'Menge muss zwischen 1 und '.self::MAX_QUANTITY.' liegen.'; }
            elseif ($quantity <= $last) { $errors['quantity_rows.'.$i.'.quantity'] = 'Mengen müssen von oben nach unten aufsteigen (größer als '.$last.').'; }
            if ($quantity > 0) { $last = max($last, $quantity); }
            // Wie der Matrix-Import: Mengenstaffeln („bis“, „ab“) benötigen PLZ- oder Freitextzonen.
            if ($zoneKind === 'none' && $form !== 'exact' && !isset($errors['quantity_rows.'.$i.'.form'])) {
                $errors['quantity_rows.'.$i.'.form'] = '„'.self::QUANTITY_FORMS[$form].'“ ist nur mit PLZ- oder Freitext-Zonenangaben importierbar.';
            }
            $rows[] = ['form' => $form, 'quantity' => $quantity, 'per_unit' => $form === 'from' && !empty($row['per_unit'])];
        }
        if ($rows === [] || count($rows) > self::MAX_ROWS) { $errors['quantity_rows'] = 'Bitte 1 bis '.self::MAX_ROWS.' Zeilen angeben.'; }
        return $rows;
    }

    /** Lademittel-Einheit in Zeilenbezeichnungen: Kurzbezeichnung bzw. Code, sonst „Lademittel“. */
    public static function unitLabel(array $loadUnit): string
    {
        foreach ([(string)($loadUnit['short_label'] ?? ''), (string)($loadUnit['code'] ?? '')] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && preg_match('/^[\p{L}][\p{L}0-9.\-]{0,15}$/uD', $candidate) === 1
                && preg_match('/^(?:kg|t|to|m|cbm|m3|eur|ldm)\.?$/iuD', $candidate) !== 1) {
                return $candidate;
            }
        }
        return 'Lademittel';
    }

    public static function weightRange(mixed $from, mixed $to): string
    {
        $from = $from === '' || $from === null ? null : self::formatNumber((float)$from);
        $to = $to === '' || $to === null ? null : self::formatNumber((float)$to);
        if ($from === null && $to === null) { return '—'; }
        if ($from === null) { return 'bis '.$to.' kg'; }
        if ($to === null) { return 'ab '.$from.' kg'; }
        return $from.' – '.$to.' kg';
    }

    public static function formatNumber(float $value): string
    {
        $decimals = abs($value - round($value)) < 0.0005 ? 0 : (abs($value * 10 - round($value * 10)) < 0.005 ? 1 : 2);
        return number_format($value, $decimals, ',', '');
    }

    private static function decimal(string $raw): ?float
    {
        $raw = str_replace(' ', '', $raw);
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/D', $raw) === 1) { $raw = str_replace('.', '', $raw); }
        $raw = str_replace(',', '.', $raw);
        return is_numeric($raw) ? (float)$raw : null;
    }

    /** @param array<string,string> $errors */
    private static function integer(mixed $raw, int $min, int $max, string $key, string $label, array &$errors): int
    {
        $text = trim((string)$raw);
        if (preg_match('/^\d{1,5}$/D', $text) !== 1 || (int)$text < $min || (int)$text > $max) {
            $errors[$key] = $label.' muss zwischen '.$min.' und '.$max.' liegen.';
            return $min;
        }
        return (int)$text;
    }

    /** @throws InvalidArgumentException */
    public static function requireValid(array $result): array
    {
        if ($result['errors']) { throw new InvalidArgumentException('invalid'); }
        return $result['settings'];
    }
}
