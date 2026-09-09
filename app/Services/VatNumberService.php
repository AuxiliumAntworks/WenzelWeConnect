<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;
use App\Support\CountryNormalizer;

final class VatNumberService
{
    public static function normalize(string $uid, string $fallbackCountry = ''): array {
        $raw = strtoupper(trim($uid));
        $raw = preg_replace('/[^A-Z0-9]/', '', $raw) ?: '';
        $country = strtoupper(substr($raw, 0, 2));
        $number = substr($raw, 2);

        if (!preg_match('/^[A-Z]{2}$/', $country)) {
            $country = strtoupper(substr(preg_replace('/[^A-Z]/', '', $fallbackCountry), 0, 2));
            $number = $raw;
        }

        // EU-VIES verwendet für Griechenland zwingend EL; Stammdaten führen häufig GR.
        if ($country === 'GR') { $country = 'EL'; }
        if ($country === 'UK') { $country = 'GB'; }
        if ($country === 'XI') { $country = 'XI'; }

        return [
            'country_code' => $country,
            'vat_number' => $number,
            'display' => $country.$number,
        ];
    }

    public static function syntaxCheck(string $uid, string $fallbackCountry = ''): array {
        $normalized = \App\Services\VatNumberService::normalize($uid, $fallbackCountry);
        $display = (string)($normalized['display'] ?? '');
        $country = (string)($normalized['country_code'] ?? '');
        $number = (string)($normalized['vat_number'] ?? '');
        if (trim($uid) === '') {
            return ['valid'=>true, 'empty'=>true, 'checked'=>false, 'uid'=>'', 'message'=>'Keine UID eingegeben.'];
        }
        if (!preg_match('/^[A-Z]{2}$/', $country) || $number === '') {
            return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer enthält kein gültiges Länderkennzeichen.'];
        }
        $patterns = [
            'AT'=>'^U\d{8}$','BE'=>'^0?\d{9}$','BG'=>'^\d{9,10}$','CY'=>'^\d{8}[A-Z]$',
            'CZ'=>'^\d{8,10}$','DE'=>'^\d{9}$','DK'=>'^\d{8}$','EE'=>'^\d{9}$',
            'ES'=>'^[A-Z0-9]\d{7}[A-Z0-9]$','FI'=>'^\d{8}$','FR'=>'^[A-Z0-9]{2}\d{9}$',
            'EL'=>'^\d{9}$','HR'=>'^\d{11}$','HU'=>'^\d{8}$','IE'=>'^[A-Z0-9]{7,9}$',
            'IT'=>'^\d{11}$','LT'=>'^(?:\d{9}|\d{12})$','LU'=>'^\d{8}$','LV'=>'^\d{11}$',
            'MT'=>'^\d{8}$','NL'=>'^\d{9}B\d{2}$','PL'=>'^\d{10}$','PT'=>'^\d{9}$',
            'RO'=>'^\d{2,10}$','SE'=>'^\d{12}$','SI'=>'^\d{8}$','SK'=>'^\d{10}$',
            'GB'=>'^(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$','XI'=>'^(?:\d{9}|\d{12})$',
            'CH'=>'^E\d{9}(?:MWST|TVA|IVA)?$',
        ];
        if (isset($patterns[$country]) && !preg_match('/'.$patterns[$country].'/', $number)) {
            return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer entspricht nicht dem erwarteten Format für '.$country.'.'];
        }

        $checksumValid = null;
        if ($country === 'AT' && preg_match('/^U(\d{8})$/', $number, $m)) {
            $digits = array_map('intval', str_split($m[1]));
            $sum = 0;
            for ($i = 0; $i < 7; $i++) {
                $value = $digits[$i] * (($i % 2 === 1) ? 2 : 1);
                $sum += intdiv($value, 10) + ($value % 10);
            }
            $checksumValid = ((10 - (($sum + 4) % 10)) % 10) === $digits[7];
        } elseif ($country === 'DE' && preg_match('/^\d{9}$/', $number)) {
            $digits = array_map('intval', str_split($number));
            $product = 10;
            for ($i = 0; $i < 8; $i++) {
                $sum = ($digits[$i] + $product) % 10;
                if ($sum === 0) { $sum = 10; }
                $product = (2 * $sum) % 11;
            }
            $checksumValid = ((11 - $product) % 10) === $digits[8];
        } elseif ($country === 'NL' && preg_match('/^(\d{9})B\d{2}$/', $number, $m)) {
            $digits = array_map('intval', str_split($m[1]));
            $sum = 0;
            for ($i = 0; $i < 8; $i++) { $sum += $digits[$i] * (9 - $i); }
            $check = $sum % 11;
            $checksumValid = $check < 10 && $check === $digits[8];
        }
        if ($checksumValid === false) {
            return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer kann formal nicht stimmen: Prüfziffer ist ungültig.'];
        }

        return [
            'valid'=>true,
            'checked'=>$checksumValid !== null,
            'uid'=>$display,
            'message'=>$checksumValid === true ? 'UID-Nummer ist formal plausibel.' : 'UID-Format ist plausibel; für dieses Land ist keine lokale Prüfzifferprüfung hinterlegt.',
        ];
    }

    public static function countryAliases(): array {
        static $aliases = null;
        if (is_array($aliases)) { return $aliases; }

        $aliases = [];
        foreach (CountryNormalizer::definitions() as $code => $labels) {
            foreach ($labels as $label) {
                $normalized = \App\Services\VatComparisonService::compareNormalize($label);
                if ($normalized !== '') { $aliases[$normalized] = $code; }
            }
        }
        return $aliases;
    }

    public static function countryCodeNormalize(string $value): string {
        return CountryNormalizer::normalize($value);
    }

    public static function duplicate(PDO $pdo, string $uid, string $fallbackCountry = '', ?int $excludeCustomerId = null): ?array {
        $normalized = \App\Services\VatNumberService::normalize($uid, $fallbackCountry);
        $needle = trim((string)($normalized['display'] ?? ''));
        if ($needle === '' || strlen($needle) < 4) { return null; }
        if (!DatabaseSchema::tableExists($pdo, 'customers')) { return null; }
        $cols = DatabaseSchema::columns($pdo, 'customers');
        if (!isset($cols['uid_number'])) { return null; }

        $select = ['id', 'name', 'uid_number'];
        foreach (['main_customer_number', 'country_code', 'status'] as $optionalColumn) {
            if (isset($cols[$optionalColumn])) { $select[] = $optionalColumn; }
        }
        $sql = 'SELECT `'.implode('`,`', array_map(static fn($c) => str_replace('`', '``', $c), $select)).'` FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number) <> ' . "''";
        $params = [];
        if ($excludeCustomerId !== null && $excludeCustomerId > 0 && isset($cols['id'])) {
            $sql .= ' AND id <> :exclude_customer_id';
            $params[':exclude_customer_id'] = $excludeCustomerId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $rowCountry = (string)($row['country_code'] ?? $fallbackCountry);
            $candidate = \App\Services\VatNumberService::normalize((string)($row['uid_number'] ?? ''), $rowCountry);
            if (trim((string)($candidate['display'] ?? '')) === $needle) {
                $row['uid_normalized'] = $needle;
                return $row;
            }
        }
        return null;
    }
}
