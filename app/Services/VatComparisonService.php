<?php
declare(strict_types=1);

namespace App\Services;

final class VatComparisonService
{
    public static function compareNormalize(string $value): string {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = mb_strtoupper(trim($value), 'UTF-8');

        // Einheitliche Schreibweise für Firmen-/Adressvergleich.
        // Ziel: reine Schreibweisen wie Str, Str., Strasse und Straße müssen 100 % ergeben.
        $map = [
            'Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS',
            '&'=>' UND ',
            ' GMBH & CO KG'=>' GMBH UND CO KG',
            ' GMBH & CO. KG'=>' GMBH UND CO KG',
            ' GESELLSCHAFT M.B.H.'=>' GMBH',
            ' GESELLSCHAFT MBH'=>' GMBH',
        ];
        $value = strtr($value, $map);

        // Satzzeichen rund um Straßenabkürzungen vorab entschärfen.
        $value = preg_replace('/\bSTR\s*\.\s*/u', 'STRASSE ', $value) ?: $value;
        $value = preg_replace('/\bST\s*\.\s*/u', 'STRASSE ', $value) ?: $value;

        // Nach Umlaut-Normalisierung wird aus STRAẞE bereits STRASSE.
        // Alle Straßen-Schreibweisen werden auf exakt denselben Token normalisiert.
        $value = preg_replace('/\b(STR|STRASSE|STRASZE|STREET|ST)\b/u', 'STRASSE', $value) ?: $value;

        // Zusammengezogene Schreibweisen normalisieren:
        // GRAZERSTRASSE 54 => GRAZER STRASSE 54
        // GRAZERSTR 54     => GRAZER STRASSE 54
        $value = preg_replace('/\b([A-Z]{3,})(STRASSE|STR)\b/u', '$1 STRASSE', $value) ?: $value;

        $value = preg_replace('/\b(GESMBH|GMBH\.|G\.M\.B\.H\.|MBH)\b/u', 'GMBH', $value) ?: $value;
        $value = preg_replace('/\b(AG\.|AKTIENGESELLSCHAFT)\b/u', 'AG', $value) ?: $value;
        $value = preg_replace('/\b(KG\.|KOMMANDITGESELLSCHAFT)\b/u', 'KG', $value) ?: $value;
        $value = preg_replace('/[^A-Z0-9]+/u', ' ', $value) ?: $value;
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?: '';
        return $value;
    }

    public static function compareNormalizeAddress(string $value): string {
        $normalized = \App\Services\VatComparisonService::compareNormalize($value);
        if ($normalized === '') { return ''; }

        $aliases = \App\Services\VatNumberService::countryAliases();
        uksort($aliases, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($aliases as $alias => $code) {
            if ($normalized === $alias) { return $code; }
            $suffix = ' '.$alias;
            if (str_ends_with($normalized, $suffix)) {
                return substr($normalized, 0, -strlen($suffix)).' '.$code;
            }
        }
        return $normalized;
    }

    public static function compareScore(string $systemValue, string $viesValue): int {
        $a = \App\Services\VatComparisonService::compareNormalize($systemValue);
        $b = \App\Services\VatComparisonService::compareNormalize($viesValue);
        if ($a === '' || $b === '') { return 0; }
        if ($a === $b) { return 100; }

        similar_text($a, $b, $percent);
        $score = (int)round($percent);

        // Bonus, wenn alle wesentlichen Wörter des kürzeren Namens enthalten sind.
        $aParts = array_values(array_filter(explode(' ', $a), static fn($v): bool => mb_strlen($v, 'UTF-8') > 1));
        $bParts = array_values(array_filter(explode(' ', $b), static fn($v): bool => mb_strlen($v, 'UTF-8') > 1));
        $short = count($aParts) <= count($bParts) ? $aParts : $bParts;
        $long = count($aParts) > count($bParts) ? $aParts : $bParts;
        if ($short) {
            $hits = 0;
            foreach ($short as $part) { if (in_array($part, $long, true)) { $hits++; } }
            $wordScore = (int)round(($hits / max(1, count($short))) * 100);
            $score = max($score, $wordScore);
        }

        return max(0, min(100, $score));
    }

    public static function compareStatus(int $score, bool $hasSystemValue = true, bool $hasViesValue = true): string {
        if (!$hasSystemValue || !$hasViesValue) { return 'unknown'; }
        if ($score >= 92) { return 'ok'; }
        if ($score >= 72) { return 'warning'; }
        return 'critical';
    }

    public static function customerAddressString(array $customer): string {
        $street = trim((string)($customer['street'] ?? ''));
        $place = trim(implode(' ', array_filter([
            (string)($customer['zip'] ?? ''),
            (string)($customer['city'] ?? ''),
        ], static fn($v): bool => trim((string)$v) !== '')));
        $country = \App\Services\VatNumberService::countryCodeNormalize((string)($customer['country_code'] ?? ''));

        // Strukturierter Snapshot für künftige Prüfberichte. Der Vergleich bleibt
        // unverändert, da die Normalisierung Zeilenumbrüche wie Leerzeichen behandelt.
        return trim(implode("\n", array_filter([$street, $place, $country], static fn($v): bool => trim((string)$v) !== '')));
    }

    public static function compareCustomerWithVies(array $customer, array $result): array {
        $systemName = trim((string)(($customer['legal_name'] ?? '') ?: ($customer['name'] ?? '')));
        $systemAddress = \App\Services\VatComparisonService::customerAddressString($customer);
        $registryName = trim((string)($result['name'] ?? ''));
        $registryAddress = trim((string)($result['address'] ?? ''));
        $provider = strtolower(trim((string)($result['registry_provider'] ?? 'vies')));
        $registryLabel = trim((string)($result['registry_label'] ?? ($provider === 'hmrc' ? 'HMRC' : 'VIES')));
        if ($registryLabel === '') { $registryLabel = $provider === 'hmrc' ? 'HMRC' : 'VIES'; }

        $nameScore = \App\Services\VatComparisonService::compareScore($systemName, $registryName);
        $nameStatus = \App\Services\VatComparisonService::compareStatus($nameScore, $systemName !== '', $registryName !== '');

        $addressScore = 0;
        $addressStatus = 'unknown';
        $addressComparisonLimited = false;
        if ($provider === 'hmrc' && !empty($result['address_is_partial'])) {
            // HMRC v2 stellt beim einfachen Lookup nur Adresszeile und Postcode bereit.
            // Daher werden ausschließlich diese tatsächlich gelieferten Komponenten verglichen;
            // ein fehlender separater Ort darf keine künstliche kritische Abweichung erzeugen.
            $systemStreet = trim((string)($customer['street'] ?? ''));
            $systemPostcode = strtoupper(preg_replace('/\s+/u', '', trim((string)($customer['zip'] ?? ''))) ?: '');
            $registryStreet = trim((string)($result['registry_address_line1'] ?? ''));
            $registryPostcode = strtoupper(preg_replace('/\s+/u', '', trim((string)($result['registry_postcode'] ?? ''))) ?: '');
            $streetScore = \App\Services\VatComparisonService::compareScore($systemStreet, $registryStreet);
            $postcodeScore = ($systemPostcode !== '' && $registryPostcode !== '')
                ? ($systemPostcode === $registryPostcode ? 100 : \App\Services\VatComparisonService::compareScore($systemPostcode, $registryPostcode))
                : 0;
            if ($systemStreet !== '' && $registryStreet !== '' && $systemPostcode !== '' && $registryPostcode !== '') {
                $addressScore = (int)round(($streetScore * 0.65) + ($postcodeScore * 0.35));
                $addressStatus = \App\Services\VatComparisonService::compareStatus($addressScore, true, true);
            }
            $addressComparisonLimited = true;
        } else {
            $addressScore = \App\Services\VatComparisonService::compareScore(
                \App\Services\VatComparisonService::compareNormalizeAddress($systemAddress),
                \App\Services\VatComparisonService::compareNormalizeAddress($registryAddress)
            );
            $addressStatus = \App\Services\VatComparisonService::compareStatus($addressScore, $systemAddress !== '', $registryAddress !== '');
        }

        $summaryParts = [];
        $summaryParts[] = $registryName === ''
            ? 'Firmenname: von '.$registryLabel.' nicht bereitgestellt'
            : 'Firmenname: '.\App\Views\VatReportFormatter::compareStatusLabel($nameStatus).' ('.$nameScore.'%)';
        if ($registryAddress === '') {
            $summaryParts[] = 'Adresse: von '.$registryLabel.' nicht bereitgestellt';
        } elseif ($addressComparisonLimited) {
            $summaryParts[] = 'Adresse: eingeschränkter HMRC-Vergleich Straße/Postcode'.($addressStatus !== 'unknown' ? ' · '.\App\Views\VatReportFormatter::compareStatusLabel($addressStatus).' ('.$addressScore.'%)' : '');
        } else {
            $summaryParts[] = 'Adresse: '.\App\Views\VatReportFormatter::compareStatusLabel($addressStatus).' ('.$addressScore.'%)';
        }

        $overall = 'ok';
        if (empty($result['ok']) || empty($result['valid'])) { $overall = 'invalid'; }
        elseif ($registryName === '' && $registryAddress === '') { $overall = 'limited'; }
        elseif ($nameStatus === 'critical' || $addressStatus === 'critical') { $overall = 'critical'; }
        elseif ($nameStatus === 'warning' || $addressStatus === 'warning') { $overall = 'warning'; }
        elseif ($addressComparisonLimited || $nameStatus === 'unknown' || $addressStatus === 'unknown') { $overall = 'limited'; }

        return [
            'system_name' => $systemName,
            'system_address' => $systemAddress,
            // Spaltennamen bleiben aus Gründen der Rückwärtskompatibilität bestehen; der Inhalt
            // stammt je nach Länderkennzeichen aus VIES oder HMRC.
            'vies_name' => $registryName,
            'vies_address' => $registryAddress,
            'name_match_score' => $nameScore,
            'address_match_score' => $addressScore,
            'name_match_status' => $nameStatus,
            'address_match_status' => $addressStatus,
            'comparison_status' => $overall,
            'comparison_summary' => implode(' · ', $summaryParts),
            'registry_provider' => $provider,
            'registry_label' => $registryLabel,
            'address_comparison_limited' => $addressComparisonLimited,
        ];
    }
}
