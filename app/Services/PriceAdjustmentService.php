<?php
declare(strict_types=1);

namespace App\Services;


final class PriceAdjustmentService
{
    public static function parse(string $raw): ?float {
        $raw = trim($raw);
        if ($raw === '') { return null; }
        $clean = preg_replace('/[^0-9,\.\-]/u', '', $raw);
        if ($clean === '' || $clean === '-' || $clean === null) { return null; }
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        }
        if (!is_numeric($clean)) { return null; }
        return (float)$clean;
    }

    public static function formatLike(string $oldRaw, float $value, int $decimals = 2): string {
        $prefix = preg_match('/^\s*€/u', $oldRaw) ? '€ ' : '';
        $suffix = preg_match('/%\s*$/u', $oldRaw) ? ' %' : (preg_match('/€\s*$/u', $oldRaw) ? ' €' : '');
        $formatted = number_format($value, $decimals, ',', '');
        return $prefix . $formatted . $suffix;
    }

    public static function adjust(float $value, float $percent, int $decimals = 2): float {
        return round($value * (1 + ($percent / 100)), max(0, min(4, $decimals)));
    }

    public static function adjustValue(mixed $value, float $percent, int $decimals, int &$changed): mixed {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $key = mb_strtolower((string)$k, 'UTF-8');
                $isPriceKey = preg_match('/(amount|preis|price|kosten|fee|tarif|wert|netto|brutto|gesamt|summe|zuschlag)/u', $key) === 1;
                if ($isPriceKey && is_string($v)) {
                    $parsed = \App\Services\PriceAdjustmentService::parse($v);
                    if ($parsed !== null) {
                        $value[$k] = \App\Services\PriceAdjustmentService::formatLike($v, \App\Services\PriceAdjustmentService::adjust($parsed, $percent, $decimals), $decimals);
                        $changed++;
                        continue;
                    }
                }
                if ($isPriceKey && is_numeric($v)) {
                    $value[$k] = \App\Services\PriceAdjustmentService::adjust((float)$v, $percent, $decimals);
                    $changed++;
                    continue;
                }
                // In Tabellen/Staffeln sind Preise oft ohne sprechenden Key gespeichert. Dort nur Werte mit Euro-Hinweis oder Dezimalbeträge erhöhen.
                if (is_string($v) && (str_contains($v, '€') || preg_match('/^\s*\d+[\.,]\d{1,4}\s*$/u', $v))) {
                    $parsed = \App\Services\PriceAdjustmentService::parse($v);
                    if ($parsed !== null) {
                        $value[$k] = \App\Services\PriceAdjustmentService::formatLike($v, \App\Services\PriceAdjustmentService::adjust($parsed, $percent, $decimals), $decimals);
                        $changed++;
                        continue;
                    }
                }
                $value[$k] = \App\Services\PriceAdjustmentService::adjustValue($v, $percent, $decimals, $changed);
            }
        }
        return $value;
    }

    public static function applyJson(?string $json, float $percent, int $decimals, int &$changed): ?string {
        $changed = 0;
        if (!$json) { return $json; }
        $data = json_decode($json, true);
        if (!is_array($data)) { return $json; }
        $new = \App\Services\PriceAdjustmentService::adjustValue($data, $percent, $decimals, $changed);
        return $changed > 0 ? json_encode($new, JSON_UNESCAPED_UNICODE) : $json;
    }
}
