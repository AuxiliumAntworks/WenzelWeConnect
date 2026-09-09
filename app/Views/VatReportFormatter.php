<?php
declare(strict_types=1);

namespace App\Views;

final class VatReportFormatter
{
    public static function compareStatusLabel(string $status): string {
        return match ($status) {
            'ok' => 'OK',
            'warning' => 'leichte Abweichung',
            'critical' => 'kritische Abweichung',
            default => 'nicht prüfbar',
        };
    }

    public static function compareStatusBadge(string $status): string {
        return match ($status) {
            'ok' => '<span class="uk-label w-badge-active">OK</span>',
            'warning' => '<span class="uk-label w-badge-disabled">Abweichung</span>',
            'critical' => '<span class="uk-label w-badge-locked">kritisch</span>',
            default => '<span class="uk-label w-badge-inactive">offen</span>',
        };
    }

    public static function reportCountryLabel(array $countries, string $countryCode): string {
        $countryCode = \App\Services\VatNumberService::countryCodeNormalize($countryCode);
        if ($countryCode === '') { return ''; }
        $label = trim((string)($countries[$countryCode] ?? $countryCode));
        if ($label === '') { return $countryCode; }
        $clean = preg_replace('/\s*\([A-Z]{2}\)\s*$/u', '', $label);
        return trim((string)($clean !== null && $clean !== '' ? $clean : $label));
    }

    public static function reportFormatStreet(string $street): string {
        $street = trim(preg_replace('/\s+/u', ' ', $street) ?: $street);
        $street = preg_replace('/,\s*/u', ', ', $street) ?: $street;
        // Häufige kompakte Schreibweisen aus Altbeständen lesbar darstellen.
        $street = preg_replace('/\b(Str\.?|Straße|Strasse|Objekt|Top|Stiege|Haus|Tür)\s*(?=\d)/iu', '$1 ', $street) ?: $street;
        return trim($street);
    }

    public static function reportFormatAddress(array $countries, string $address, string $countryCode = ''): string {
        $address = html_entity_decode(trim($address), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($address === '') { return '—'; }

        $countryCode = \App\Services\VatNumberService::countryCodeNormalize($countryCode);
        $address = preg_replace('/\r\n?|<br\s*\/?\s*>/iu', "\n", $address) ?: $address;
        $lines = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), preg_split('/\n+/', $address) ?: []), static fn(string $v): bool => $v !== ''));
        if (!$lines) { return '—'; }

        $countryTokens = array_values(array_unique(array_filter([
            $countryCode,
            $countryCode === 'GR' ? 'EL' : '',
        ], static fn(string $v): bool => $v !== '')));
        if (!$countryCode && preg_match('/\s([A-Z]{2})$/u', (string)end($lines), $countryMatch)) {
            $countryCode = strtoupper((string)$countryMatch[1]);
            if ($countryCode === 'EL') { $countryCode = 'GR'; }
            $countryTokens = array_values(array_unique(array_filter([$countryCode, $countryCode === 'GR' ? 'EL' : ''])));
        }

        // Ein alleinstehendes Länderkennzeichen am Ende entfernen.
        while ($lines && $countryTokens) {
            $last = strtoupper(trim((string)end($lines)));
            if (in_array($last, $countryTokens, true)) { array_pop($lines); continue; }
            break;
        }

        $postalCores = [
            'AT'=>'\d{4}','BE'=>'\d{4}','BG'=>'\d{4}','CY'=>'\d{4}','CZ'=>'\d{3}\s?\d{2}','DE'=>'\d{5}',
            'DK'=>'\d{4}','EE'=>'\d{5}','GR'=>'\d{3}\s?\d{2}','ES'=>'\d{5}','FI'=>'\d{5}','FR'=>'\d{5}',
            'HR'=>'\d{5}','HU'=>'\d{4}','IT'=>'\d{5}','LT'=>'\d{5}','LU'=>'\d{4}','LV'=>'\d{4}',
            'MT'=>'[A-Z]{3}\s?\d{4}','NL'=>'\d{4}\s?[A-Z]{2}','PL'=>'\d{2}-\d{3}','PT'=>'\d{4}-\d{3}',
            'RO'=>'\d{6}','SE'=>'\d{3}\s?\d{2}','SI'=>'\d{4}','SK'=>'\d{3}\s?\d{2}',
            'XI'=>'BT\d{1,2}\s?\d[A-Z]{2}','GB'=>'[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}','IE'=>'[A-Z0-9]{3}\s?[A-Z0-9]{4}',
        ];
        $postalCore = $postalCores[$countryCode] ?? '[A-Z0-9][A-Z0-9 -]{2,9}';
        $prefixTokens = array_values(array_unique(array_filter([$countryCode, $countryCode === 'GR' ? 'EL' : ''])));
        $prefixPattern = '';
        if ($prefixTokens) {
            $escaped = array_map(static fn(string $v): string => preg_quote($v, '/'), $prefixTokens);
            $prefixPattern = '(?:(?:'.implode('|', $escaped).')\s*[-–—]?\s*)?';
        }
        $postalPattern = '/^'.$prefixPattern.'('.$postalCore.')\s+(.+)$/iu';

        $streetLines = [];
        $zip = '';
        $city = '';
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (preg_match($postalPattern, $lines[$i], $m)) {
                $zip = strtoupper(trim((string)($m[1] ?? '')));
                $city = trim((string)($m[2] ?? ''));
                $streetLines = array_slice($lines, 0, $i);
                break;
            }
        }

        // Ältere Prüfdatensätze wurden als Einzeiler gespeichert:
        // "Straße 1 2355 Wiener Neudorf AT".
        if ($zip === '' && count($lines) === 1) {
            $line = (string)$lines[0];
            if ($countryTokens) {
                $line = preg_replace('/\s+(?:'.implode('|', array_map(static fn(string $v): string => preg_quote($v, '/'), $countryTokens)).')$/iu', '', $line) ?: $line;
            }
            $inlinePattern = '/^(.+?)\s+'.$prefixPattern.'('.$postalCore.')\s+(.+)$/iu';
            if (preg_match($inlinePattern, $line, $m)) {
                $streetLines = [trim((string)($m[1] ?? ''))];
                $zip = strtoupper(trim((string)($m[2] ?? '')));
                $city = trim((string)($m[3] ?? ''));
            }
        }

        if ($zip !== '' && $city !== '') {
            $street = \App\Views\VatReportFormatter::reportFormatStreet(implode(', ', array_filter($streetLines, static fn($v): bool => trim((string)$v) !== '')));
            $country = \App\Views\VatReportFormatter::reportCountryLabel($countries, $countryCode);
            return trim(implode("\n", array_filter([
                $street,
                trim($zip.' '.$city),
                $country,
            ], static fn($v): bool => trim((string)$v) !== '')));
        }

        // Falls die Struktur nicht sicher erkannt wird, wenigstens bestehende Zeilen
        // sauber darstellen und keine Daten erfinden.
        return trim(implode("\n", array_map('App\\Views\\VatReportFormatter::reportFormatStreet', $lines)));
    }

    public static function comparisonOverallBadge(string $status): string {
        return match ($status) {
            'ok' => '<span class="uk-label w-badge-active">Daten OK</span>',
            'warning' => '<span class="uk-label w-badge-disabled">Warnung</span>',
            'limited' => '<span class="uk-label w-badge-disabled">UID gültig · Stammdaten fehlen</span>',
            'critical' => '<span class="uk-label w-badge-locked">kritisch</span>',
            'invalid' => '<span class="uk-label w-badge-locked">UID ungültig</span>',
            default => '<span class="uk-label w-badge-inactive">offen</span>',
        };
    }

    public static function checkBadge(bool $ok, bool $valid): string {
        if ($ok && $valid) { return '<span class="uk-label w-badge-active">gültig</span>'; }
        if ($ok && !$valid) { return '<span class="uk-label w-badge-locked">ungültig</span>'; }
        return '<span class="uk-label w-badge-disabled">nicht geprüft</span>';
    }
}
