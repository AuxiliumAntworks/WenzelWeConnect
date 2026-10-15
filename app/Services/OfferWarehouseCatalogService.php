<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferWarehouseCatalogService
{
    public static function settingsList(string $key, array $fallback = []): array {
        $raw = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, '');
        if ($raw === '') { return $fallback; }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) { return $fallback; }
        $values = [];
        foreach ($decoded as $value) {
            if (is_array($value)) {
                $value = $value['name'] ?? $value['label'] ?? $value['location'] ?? '';
            }
            $value = trim((string)$value);
            if ($value !== '') { $values[] = $value; }
        }
        return $values ?: $fallback;
    }

    public static function locationRowsFromText(string $text): array {
        $rows = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string)$line);
            if ($line === '' || str_starts_with($line, '#')) { continue; }
            $parts = array_map(static fn($v) => trim((string)$v), explode('|', $line));
            $name = trim((string)($parts[0] ?? ''));
            if ($name === '') { continue; }
            $key = mb_strtolower($name, 'UTF-8');
            if (isset($seen[$key])) { continue; }
            $seen[$key] = true;
            $email = trim((string)($parts[1] ?? ''));
            $label = trim((string)($parts[2] ?? ''));
            $rows[] = [
                'name' => $name,
                'order_email' => $email,
                'order_email_name' => $label,
            ];
        }
        return $rows;
    }

    /** Parse an already captured locations value without consulting application settings. */
    public static function locationRowsFromJson(string $raw, array $fallback = []): array {
        if ($raw === '') { return $fallback; }
        try { $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return $fallback; }
        if (!is_array($decoded) || !array_is_list($decoded)) { return $fallback; }
        $rows = [];
        $seen = [];
        foreach ($decoded as $row) {
            if (is_array($row)) {
                $name = trim((string)($row['name'] ?? $row['label'] ?? $row['location'] ?? ''));
                $email = trim((string)($row['order_email'] ?? $row['email'] ?? $row['mail'] ?? ''));
                $label = trim((string)($row['order_email_name'] ?? $row['display_name'] ?? $row['title'] ?? ''));
            } else {
                $parsed = self::locationRowsFromText((string)$row);
                if (!$parsed) { continue; }
                $name = (string)$parsed[0]['name'];
                $email = (string)$parsed[0]['order_email'];
                $label = (string)$parsed[0]['order_email_name'];
            }
            if ($name === '') { continue; }
            $key = mb_strtolower($name, 'UTF-8');
            if (isset($seen[$key])) { continue; }
            $seen[$key] = true;
            $resolved = ['name'=>$name, 'order_email'=>$email, 'order_email_name'=>$label];
            if (is_array($row) && array_key_exists('delivery_hours', $row)) {
                $resolved['delivery_hours'] = WarehouseDeliveryHours::normalize($row['delivery_hours']);
            }
            if (is_array($row) && array_intersect(WarehouseDeliveryHours::ADDRESS_FIELDS, array_keys($row))) $resolved += WarehouseDeliveryHours::addressFields($row);
            $rows[] = $resolved;
        }
        return $rows ?: $fallback;
    }

    public static function locationRows(): array {
        $raw = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_locations_json', '');
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        $rows = [];
        $seen = [];
        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                if (is_array($row)) {
                    $name = trim((string)($row['name'] ?? $row['label'] ?? $row['location'] ?? ''));
                    $email = trim((string)($row['order_email'] ?? $row['email'] ?? $row['mail'] ?? ''));
                    $label = trim((string)($row['order_email_name'] ?? $row['display_name'] ?? $row['title'] ?? ''));
                } else {
                    $parts = self::locationRowsFromText((string)$row);
                    if (!$parts) { continue; }
                    $row = $parts[0];
                    $name = (string)$row['name'];
                    $email = (string)$row['order_email'];
                    $label = (string)$row['order_email_name'];
                }
                if ($name === '') { continue; }
                $key = mb_strtolower($name, 'UTF-8');
                if (isset($seen[$key])) { continue; }
                $seen[$key] = true;
                $resolved = ['name'=>$name, 'order_email'=>$email, 'order_email_name'=>$label];
                if (array_key_exists('delivery_hours', $row)) {
                    $resolved['delivery_hours'] = WarehouseDeliveryHours::normalize($row['delivery_hours']);
                }
                if (array_intersect(WarehouseDeliveryHours::ADDRESS_FIELDS, array_keys($row))) $resolved += WarehouseDeliveryHours::addressFields($row);
                $rows[] = $resolved;
            }
        }
        if (!$rows) { $rows = [['name'=>'Lager Werndorf', 'order_email'=>'', 'order_email_name'=>'']]; }
        return $rows;
    }

    public static function locationsSettingsText(): string {
        $lines = [];
        foreach (self::locationRows() as $row) {
            $line = (string)$row['name'];
            if (trim((string)($row['order_email'] ?? '')) !== '' || trim((string)($row['order_email_name'] ?? '')) !== '') {
                $line .= ' | '.(string)($row['order_email'] ?? '');
            }
            if (trim((string)($row['order_email_name'] ?? '')) !== '') {
                $line .= ' | '.(string)$row['order_email_name'];
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    public static function locationByName(string $name, ?array $locationRows = null): ?array {
        $needle = mb_strtolower(trim($name), 'UTF-8');
        if ($needle === '') { return null; }
        foreach ($locationRows ?? self::locationRows() as $row) {
            if (mb_strtolower(trim((string)$row['name']), 'UTF-8') === $needle) { return $row; }
        }
        return null;
    }

    public static function settingsLines(string $key): array {
        $raw = (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, '');
        return self::linesFromText($raw);
    }

    public static function linesFromText(string $raw): array {
        if ($raw === '') { return []; }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) { return array_values(array_map('strval', $decoded)); }
        return preg_split('/\R/u', $raw) ?: [];
    }

    public static function optionCode(string $value, string $fallbackPrefix = 'option'): string {
        $value = trim($value);
        if ($value === '') { $value = $fallbackPrefix; }
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ß'=>'ss'];
        $code = strtolower(strtr($value, $map));
        $code = preg_replace('/[^a-z0-9]+/u', '_', $code) ?: '';
        $code = trim($code, '_');
        return substr($code !== '' ? $code : $fallbackPrefix, 0, 80);
    }

    public static function parsePipeRows(string $key, int $minParts = 2): array {
        $raw = (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, '');
        return self::pipeRowsFromText($raw, $minParts);
    }

    public static function pipeRowsFromText(string $raw, int $minParts = 2): array {
        $rows = [];
        foreach (self::linesFromText($raw) as $line) {
            $line = trim((string)$line);
            if ($line === '' || str_starts_with($line, '#')) { continue; }
            $parts = array_map(static fn($v) => trim((string)$v), explode('|', $line));
            if (count($parts) < $minParts) { continue; }
            $rows[] = $parts;
        }
        return $rows;
    }

    public static function locations(): array {
        return array_values(array_filter(array_map(static fn($row) => trim((string)($row['name'] ?? '')), self::locationRows())));
    }

    public static function services(): array {
        return self::settingsList('warehouse_logistics_services_json', [
            'Entladen und Einlagern von angelieferter Ware',
            'Ladehilfe für Monteure bei schweren Teilen',
        ]);
    }

    public static function defaultModuleDefinitions(): array {
        return [
            'inbound' => [
                'label' => 'Einlagern',
                'units' => [
                    'per_loading_unit' => 'je Lademittel',
                    'per_ton' => 'je Tonne',
                    'per_operation' => 'je Vorgang',
                ],
                'hint' => 'Wareneingang, Entladung, Kontrolle und Einlagerung.',
            ],
            'outbound' => [
                'label' => 'Auslagern',
                'units' => [
                    'per_loading_unit' => 'je Lademittel',
                    'per_ton' => 'je Tonne',
                    'per_operation' => 'je Vorgang',
                ],
                'hint' => 'Auslagerung und Übergabe der Ware.',
            ],
            'storage' => [
                'label' => 'Lagerkosten',
                'units' => [
                    'per_day_per_loading_unit' => 'je Tag je Lademittel',
                    'per_day_per_ton' => 'je Tag je Tonne',
                    'per_day_per_sqm' => 'je Tag je m²',
                    'per_week_per_loading_unit' => 'je Woche je Lademittel',
                    'per_week_per_ton' => 'je Woche je Tonne',
                    'per_week_per_sqm' => 'je Woche je m²',
                    'per_month_per_loading_unit' => 'je Monat je Lademittel',
                    'per_month_per_ton' => 'je Monat je Tonne',
                    'per_month_per_sqm' => 'je Monat je m²',
                    'per_year_per_loading_unit' => 'je Jahr je Lademittel',
                    'per_year_per_ton' => 'je Jahr je Tonne',
                    'per_year_per_sqm' => 'je Jahr je m²',
                    'flat' => 'pauschal',
                ],
                'hint' => 'Lagerart, Lagerort und laufende Lagerkosten.',
            ],
            'order_handling' => [
                'label' => 'Auftragsabwicklung und Dokumentation',
                'units' => [
                    'per_shipment' => 'je Sendung',
                    'per_loading_unit' => 'je Lademittel',
                    'per_ton' => 'je Tonne',
                ],
                'hint' => 'Auftragsbearbeitung, Dokumentation und administrative Abwicklung.',
            ],
            'commissioning' => [
                'label' => 'Kommissions-Auslagerung und Bereitstellung Transport',
                'units' => [
                    'per_shipment' => 'je Sendung',
                    'per_loading_unit' => 'je Lademittel',
                    'per_ton' => 'je Tonne',
                ],
                'hint' => 'Kommissionierung, Auslagerung und Bereitstellung für den Weitertransport.',
            ],
            'serial_capture' => [
                'label' => 'Seriennummernerfassung',
                'units' => [
                    'per_loading_unit' => 'pro Lademittel',
                    'per_shipment' => 'pro Sendung',
                    'per_ton' => 'je Tonne',
                ],
                'hint' => 'Erfassung und Dokumentation von Seriennummern.',
            ],
            'special_services' => [
                'label' => 'Beauftragte Sonderleistungen',
                'units' => [
                    'per_30min_started' => 'je angefangene 1/2-Stunde',
                    'per_hour_started' => 'je angefangene Stunde',
                    'per_ton' => 'je Tonne',
                ],
                'hint' => 'Sonderleistungen nach Aufwand.',
            ],
        ];
    }

    public static function moduleDefinitions(): array {
        $moduleText = (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_module_types_text', '');
        $unitText = (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_unit_options_text', '');
        return self::moduleDefinitionsFromText($moduleText, $unitText);
    }

    /** Build a stable catalog from captured values; performs no database read. */
    public static function moduleDefinitionsFromText(string $moduleText, string $unitText): array {
        $defaults = self::defaultModuleDefinitions();
        $moduleRows = self::pipeRowsFromText($moduleText, 2);
        $defs = [];
        if ($moduleRows) {
            foreach ($moduleRows as $row) {
                $code = self::optionCode((string)($row[0] ?? ''), 'module');
                $label = trim((string)($row[1] ?? ''));
                if ($code === '' || $label === '') { continue; }
                $defs[$code] = [
                    'label' => $label,
                    'units' => (array)($defaults[$code]['units'] ?? []),
                    'hint' => trim((string)($row[2] ?? ($defaults[$code]['hint'] ?? ''))),
                ];
            }
        }
        if (!$defs) { $defs = $defaults; }

        $unitRows = self::pipeRowsFromText($unitText, 3);
        if ($unitRows) {
            foreach ($defs as $type => $def) { $defs[$type]['units'] = []; }
            foreach ($unitRows as $row) {
                $type = self::optionCode((string)($row[0] ?? ''), 'module');
                $unitCode = self::optionCode((string)($row[1] ?? ''), 'unit');
                $label = trim((string)($row[2] ?? ''));
                if ($type === '' || $unitCode === '' || $label === '') { continue; }
                if (!isset($defs[$type])) {
                    $defs[$type] = [
                        'label' => (string)($defaults[$type]['label'] ?? $type),
                        'units' => [],
                        'hint' => (string)($defaults[$type]['hint'] ?? ''),
                    ];
                }
                $defs[$type]['units'][$unitCode] = $label;
            }
        }

        $fallbackUnits = (array)($defaults['storage']['units'] ?? ['flat'=>'pauschal']);
        foreach ($defs as $type => $def) {
            if (empty($def['units']) || !is_array($def['units'])) { $defs[$type]['units'] = $fallbackUnits; }
            if (trim((string)($def['label'] ?? '')) === '') { $defs[$type]['label'] = (string)$type; }
        }
        return $defs ?: $defaults;
    }

    public static function moduleTypesSettingsText(): string {
        $stored = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_module_types_text', ''));
        if ($stored !== '') { return $stored; }
        $lines = [];
        foreach (self::defaultModuleDefinitions() as $code => $def) {
            $lines[] = $code.' | '.(string)($def['label'] ?? $code).' | '.(string)($def['hint'] ?? '');
        }
        return implode("\n", $lines);
    }

    public static function unitOptionsSettingsText(): string {
        $stored = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_unit_options_text', ''));
        if ($stored !== '') { return $stored; }
        $lines = [];
        foreach (self::defaultModuleDefinitions() as $type => $def) {
            foreach ((array)($def['units'] ?? []) as $unit => $label) {
                $lines[] = $type.' | '.$unit.' | '.$label;
            }
        }
        return implode("\n", $lines);
    }

    public static function storageTypesSettingsText(): string {
        $stored = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_storage_types_text', ''));
        if ($stored !== '') { return $stored; }
        $lines = [];
        foreach (['Blocklager'=>'Blocklager','Regallager'=>'Regallager','Freigelände'=>'Freigelände'] as $value => $label) {
            $lines[] = $value.' | '.$label;
        }
        return implode("\n", $lines);
    }

    public static function moduleTypeLabel(string $type, ?array $definitions = null): string {
        $defs = $definitions ?? self::moduleDefinitions();
        return (string)($defs[$type]['label'] ?? $type);
    }

    public static function normalizeTitleCompare(string $value): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        $value = mb_strtolower($value, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?: '';
        return $value;
    }

    public static function moduleTitleMatchesDefault(string $title, string $type, ?array $definitions = null): bool {
        return self::normalizeTitleCompare($title) === self::normalizeTitleCompare(self::moduleTypeLabel($type, $definitions));
    }

    public static function moduleTitleIsDefaultForOtherType(string $title, string $type, ?array $definitions = null): bool {
        $titleKey = self::normalizeTitleCompare($title);
        if ($titleKey === '') { return false; }
        foreach ($definitions ?? self::moduleDefinitions() as $candidateType => $def) {
            if ((string)$candidateType === $type) { continue; }
            if ($titleKey === self::normalizeTitleCompare((string)($def['label'] ?? $candidateType))) { return true; }
        }
        return false;
    }

    public static function moduleUnitLabel(string $type, string $unit, ?array $definitions = null): string {
        $defs = $definitions ?? self::moduleDefinitions();
        $unit = self::normalizeModuleUnit($type, $unit);
        $units = (array)($defs[$type]['units'] ?? []);
        return (string)($units[$unit] ?? $unit);
    }

    public static function normalizeModuleUnit(string $type, string $unit): string {
        $type = trim($type);
        $unit = trim($unit);
        $normalized = mb_strtolower(str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $unit), 'UTF-8');
        $normalized = preg_replace('/[^a-z0-9]+/u', '', $normalized) ?: '';
        if ($type === 'storage') {
            $map = [
                'perloadingunit' => 'per_day_per_loading_unit',
                'perday' => 'per_day_per_loading_unit',
                'protag' => 'per_day_per_loading_unit',
                'jetag' => 'per_day_per_loading_unit',
                'tagjelademittel' => 'per_day_per_loading_unit',
                'jetagjelademittel' => 'per_day_per_loading_unit',
                'perdayperton' => 'per_day_per_ton',
                'perdaypertonne' => 'per_day_per_ton',
                'protagjetonne' => 'per_day_per_ton',
                'jetagjetonne' => 'per_day_per_ton',
                'tagjetonne' => 'per_day_per_ton',
                'perdaypersqm' => 'per_day_per_sqm',
                'perdayperm2' => 'per_day_per_sqm',
                'perdayperqm' => 'per_day_per_sqm',
                'perdayperquadratmeter' => 'per_day_per_sqm',
                'protagjem2' => 'per_day_per_sqm',
                'protagjeqm' => 'per_day_per_sqm',
                'protagjequadratmeter' => 'per_day_per_sqm',
                'jetagjem2' => 'per_day_per_sqm',
                'jetagjeqm' => 'per_day_per_sqm',
                'jetagjequadratmeter' => 'per_day_per_sqm',
                'tagjem2' => 'per_day_per_sqm',
                'tagjeqm' => 'per_day_per_sqm',
                'tagjequadratmeter' => 'per_day_per_sqm',
                'perweek' => 'per_week_per_loading_unit',
                'prowoche' => 'per_week_per_loading_unit',
                'jewoche' => 'per_week_per_loading_unit',
                'wochejelademittel' => 'per_week_per_loading_unit',
                'jewochejelademittel' => 'per_week_per_loading_unit',
                'perweekperton' => 'per_week_per_ton',
                'perweekpertonne' => 'per_week_per_ton',
                'prowochejetonne' => 'per_week_per_ton',
                'jewochejetonne' => 'per_week_per_ton',
                'wochejetonne' => 'per_week_per_ton',
                'perweekpersqm' => 'per_week_per_sqm',
                'perweekperm2' => 'per_week_per_sqm',
                'perweekperqm' => 'per_week_per_sqm',
                'perweekperquadratmeter' => 'per_week_per_sqm',
                'prowochejem2' => 'per_week_per_sqm',
                'prowochejeqm' => 'per_week_per_sqm',
                'prowochejequadratmeter' => 'per_week_per_sqm',
                'jewochejem2' => 'per_week_per_sqm',
                'jewochejeqm' => 'per_week_per_sqm',
                'jewochejequadratmeter' => 'per_week_per_sqm',
                'wochejem2' => 'per_week_per_sqm',
                'wochejeqm' => 'per_week_per_sqm',
                'wochejequadratmeter' => 'per_week_per_sqm',
                'permonth' => 'per_month_per_loading_unit',
                'promonat' => 'per_month_per_loading_unit',
                'jemonat' => 'per_month_per_loading_unit',
                'monatjelademittel' => 'per_month_per_loading_unit',
                'jemonatjelademittel' => 'per_month_per_loading_unit',
                'permonthperton' => 'per_month_per_ton',
                'permonthpertonne' => 'per_month_per_ton',
                'promonatjetonne' => 'per_month_per_ton',
                'jemonatjetonne' => 'per_month_per_ton',
                'monatjetonne' => 'per_month_per_ton',
                'permonthpersqm' => 'per_month_per_sqm',
                'permonthperm2' => 'per_month_per_sqm',
                'permonthperqm' => 'per_month_per_sqm',
                'permonthperquadratmeter' => 'per_month_per_sqm',
                'promonatjem2' => 'per_month_per_sqm',
                'promonatjeqm' => 'per_month_per_sqm',
                'promonatjequadratmeter' => 'per_month_per_sqm',
                'jemonatjem2' => 'per_month_per_sqm',
                'jemonatjeqm' => 'per_month_per_sqm',
                'jemonatjequadratmeter' => 'per_month_per_sqm',
                'monatjem2' => 'per_month_per_sqm',
                'monatjeqm' => 'per_month_per_sqm',
                'monatjequadratmeter' => 'per_month_per_sqm',
                'peryear' => 'per_year_per_loading_unit',
                'projahr' => 'per_year_per_loading_unit',
                'jejahr' => 'per_year_per_loading_unit',
                'jahrjelademittel' => 'per_year_per_loading_unit',
                'jejahrjelademittel' => 'per_year_per_loading_unit',
                'peryearperton' => 'per_year_per_ton',
                'peryearpertonne' => 'per_year_per_ton',
                'projahrjetonne' => 'per_year_per_ton',
                'jejahrjetonne' => 'per_year_per_ton',
                'jahrjetonne' => 'per_year_per_ton',
                'peryearpersqm' => 'per_year_per_sqm',
                'peryearperm2' => 'per_year_per_sqm',
                'peryearperqm' => 'per_year_per_sqm',
                'peryearperquadratmeter' => 'per_year_per_sqm',
                'projahrjem2' => 'per_year_per_sqm',
                'projahrjeqm' => 'per_year_per_sqm',
                'projahrjequadratmeter' => 'per_year_per_sqm',
                'jejahrjem2' => 'per_year_per_sqm',
                'jejahrjeqm' => 'per_year_per_sqm',
                'jejahrjequadratmeter' => 'per_year_per_sqm',
                'jahrjem2' => 'per_year_per_sqm',
                'jahrjeqm' => 'per_year_per_sqm',
                'jahrjequadratmeter' => 'per_year_per_sqm',
                'pauschal' => 'flat',
                'flat' => 'flat',
                'fix' => 'flat',
            ];
            if (isset($map[$normalized])) { return $map[$normalized]; }
        }
        if (in_array($normalized, ['perton', 'pertonne', 'protonne', 'jetonne', 'tonne'], true)) {
            return 'per_ton';
        }
        return $unit;
    }

    public static function storageTypeOptions(): array {
        $raw = (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'warehouse_logistics_storage_types_text', '');
        return self::storageTypeOptionsFromText($raw);
    }

    public static function storageTypeOptionsFromText(string $raw): array {
        $defaults = [
            '' => 'Keine Angabe',
            'Blocklager' => 'Blocklager',
            'Regallager' => 'Regallager',
            'Freigelände' => 'Freigelände',
        ];
        $rows = self::pipeRowsFromText($raw, 1);
        if (!$rows) { return $defaults; }
        $options = ['' => 'Keine Angabe'];
        foreach ($rows as $row) {
            $value = trim((string)($row[0] ?? ''));
            $label = trim((string)($row[1] ?? $value));
            if ($value === '' || $label === '') { continue; }
            $options[$value] = $label;
        }
        return count($options) > 1 ? $options : $defaults;
    }

    public static function normalizeStorageType(string $value, ?array $options = null): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        $normalized = mb_strtolower(str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $value), 'UTF-8');
        $normalized = preg_replace('/[^a-z0-9]+/u', '', $normalized) ?: '';
        $map = [
            'halle' => 'Blocklager',
            'hallenlager' => 'Blocklager',
            'block' => 'Blocklager',
            'blocklager' => 'Blocklager',
            'regal' => 'Regallager',
            'regallager' => 'Regallager',
            'freigelaende' => 'Freigelände',
            'freigelande' => 'Freigelände',
            'freigeande' => 'Freigelände',
            'freiflaeche' => 'Freigelände',
            'freiflache' => 'Freigelände',
            'aussenlager' => 'Freigelände',
            'auszenlager' => 'Freigelände',
        ];
        if (isset($map[$normalized])) { return $map[$normalized]; }
        return array_key_exists($value, $options ?? self::storageTypeOptions()) ? $value : '';
    }

    /** Ensure the existing warehouse block and structure mapping are available. */
    public static function ensureBlock(PDO $pdo, int $userId): void
    {
        $exists = $pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1');
        $exists->execute([':code'=>'warehouse.logistics']);
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_structure_rules')) {
            $pdo->exec("INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) VALUES ('warehouse_logistics','Lagerlogistik','logistics_container',145,1,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),parent_key=VALUES(parent_key),numbering_enabled=1,is_superblock=0,is_active=1,updated_at=NOW()");
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'structure_area_key')) {
            $pdo->exec("UPDATE offer_blocks SET structure_area_key='warehouse_logistics' WHERE code='warehouse.logistics'");
        }
        if (!$exists->fetchColumn()) {
            $category = (int)($pdo->query('SELECT id FROM offer_block_categories ORDER BY id LIMIT 1')->fetchColumn() ?: 1);
            $stmt = $pdo->prepare('INSERT INTO offer_blocks (category_id,code,name,description,block_type,group_code,sector_code,default_title,default_content,default_text_align,default_data_json,config_json,is_required,is_repeatable,sort_order,is_active,created_by,updated_by,created_at,updated_at) VALUES (:category,:code,:name,:description,:type,:group_code,:sector,:title,:content,:align,:data,:config,0,1,175,1,:uid1,:uid2,NOW(),NOW())');
            $stmt->execute([':category'=>$category,':code'=>'warehouse.logistics',':name'=>'Lagerlogistik',':description'=>'Strukturierter Baustein für Lagerstandort, Lagerfläche, Services, Kosten und Verfügbarkeit.',':type'=>'custom',':group_code'=>'warehouse_logistics',':sector'=>'warehouse',':title'=>'Lagerlogistik',':content'=>'',':align'=>'left',':data'=>json_encode(['editor'=>'warehouse_logistics','warehouse'=>[]],JSON_UNESCAPED_UNICODE),':config'=>json_encode(['editor'=>'warehouse_logistics'],JSON_UNESCAPED_UNICODE),':uid1'=>$userId,':uid2'=>$userId]);
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'structure_area_key')) {
                $pdo->exec("UPDATE offer_blocks SET structure_area_key='warehouse_logistics' WHERE code='warehouse.logistics'");
            }
        }
    }

    /** Persist the catalog values after the controller has checked access and CSRF. */
    public static function saveSettings(array $post): void
    {
        $locations = self::locationRowsFromText((string)($post['locations'] ?? ''));
        $services = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($post['services'] ?? '')) ?: [])));
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'warehouse_logistics_locations_json', json_encode($locations, JSON_UNESCAPED_UNICODE), 'json', 'Lagerstandorte', 'Auswahlwerte für den Lagerlogistik-Baustein.');
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'warehouse_logistics_services_json', json_encode($services, JSON_UNESCAPED_UNICODE), 'json', 'Lagerlogistik-Services', 'Checkbox-Services für den Lagerlogistik-Baustein.');
        foreach (['module_types_text' => 'Modularten', 'unit_options_text' => 'Einheiten', 'storage_types_text' => 'Lagerarten'] as $field => $label) {
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'warehouse_logistics_'.$field, trim((string)($post[$field] ?? '')), 'text', 'Lagerlogistik '.$label, 'Auswahlwerte für den Lagerlogistik-Baustein.');
        }
    }

    public static function settingsViewData(): array
    {
        return [
            'locationsText' => self::locationsSettingsText(),
            'services' => self::services(),
            'moduleTypesText' => self::moduleTypesSettingsText(),
            'unitOptionsText' => self::unitOptionsSettingsText(),
            'storageTypesText' => self::storageTypesSettingsText(),
        ];
    }
}
