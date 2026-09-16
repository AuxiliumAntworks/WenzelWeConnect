<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\CountryNormalizer;
use PDO;
use RuntimeException;

final class MonthlyVatCountryPolicyService
{
    public const SETTING = 'monthly_vat_check_excluded_countries';
    // EU membership, not the list of countries/territories supported by VIES.
    public const EU_COUNTRIES = ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'];

    public static function normalize(mixed $codes): array
    {
        if (!is_array($codes)) { throw new RuntimeException('Bitte die ausgeschlossenen Länder als Liste auswählen.'); }
        $result = [];
        foreach ($codes as $code) {
            if (!is_string($code)) { throw new RuntimeException('Ungültiger Eintrag in der Länder-Blacklist.'); }
            $code = CountryNormalizer::normalize($code);
            if (!preg_match('/^[A-Z]{2}$/D', $code)) { throw new RuntimeException('Ungültiges Länderkennzeichen in der Blacklist.'); }
            $result[$code] = $code;
        }
        sort($result, SORT_STRING);
        return array_values($result);
    }

    public static function excluded(PDO $pdo): array
    {
        // A read error must not silently re-enable excluded countries.
        $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key AND is_active=1 LIMIT 1');
        $stmt->execute([':key'=>self::SETTING]);
        $value = $stmt->fetchColumn();
        if ($value === false || $value === null || trim((string)$value) === '') { return []; }
        return self::normalize(json_decode((string)$value, true, 512, JSON_THROW_ON_ERROR));
    }

    public static function save(PDO $pdo, array $codes): void
    {
        OfferSettingStore::save($pdo, self::SETTING, json_encode(self::normalize($codes), JSON_THROW_ON_ERROR), 'json',
            'UID-Prüfung: ausgeschlossene Länder', 'Länderkennzeichen, die in manuellen und automatischen Monatsprüfungen übersprungen werden.');
    }

    public static function country(array $customer): string
    {
        $normalized = VatNumberService::normalize((string)($customer['uid_number'] ?? ''), (string)($customer['country_code'] ?? ''));
        return CountryNormalizer::normalize((string)$normalized['country_code']);
    }

    /** Ordered candidate SQL is supplied by the monthly-run service, never by a request. */
    public static function firstAllowed(PDO $pdo, string $sql, array $params, ?array $countries = null): ?array
    {
        $excluded = self::excluded($pdo);
        $limit = $excluded || $countries !== null ? 200 : 1;
        $offset = 0;
        do {
            $stmt = $pdo->prepare($sql.' LIMIT '.$limit.' OFFSET '.$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $customer) {
                if (!in_array(self::country($customer), $excluded, true) && ($countries === null || in_array(self::country($customer), $countries, true))) { return $customer; }
            }
            $offset += $limit;
        } while (count($rows) === $limit);
        return null;
    }

    public static function candidateCount(PDO $pdo, ?int $runId = null, ?array $countries = null): int
    {
        $excluded = self::excluded($pdo);
        if ($runId !== null) $countries = MonthlyVatScopeService::forRun($pdo, $runId);
        $filtered = $excluded || $countries !== null;
        $where = "c.uid_number IS NOT NULL AND TRIM(c.uid_number)<>'' AND ".MonthlyVatCustomerPolicyService::customerCondition($pdo);
        if ($runId !== null) {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM monthly_vat_check_rows r WHERE r.run_id=:run_id AND r.customer_id=c.id)';
        }
        $select = $filtered ? 'c.uid_number,c.country_code' : 'COUNT(*)';
        $stmt = $pdo->prepare('SELECT '.$select.' FROM customers c WHERE '.$where);
        $stmt->execute($runId !== null ? [':run_id'=>$runId] : []);
        if (!$filtered) { return (int)$stmt->fetchColumn(); }
        $count = 0;
        while ($customer = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!in_array(self::country($customer), $excluded, true) && ($countries === null || in_array(self::country($customer), $countries, true))) { $count++; }
        }
        return $count;
    }

    public static function pageData(PDO $pdo): array
    {
        $excluded = self::excluded($pdo);
        $options = [];
        foreach (CountryNormalizer::definitions() as $code => $names) {
            $name = $code;
            foreach ($names as $candidate) {
                if (mb_strlen($candidate, 'UTF-8') > 3) { $name = $candidate; break; }
            }
            $options[$code] = $name.' ('.$code.')';
        }
        foreach (CountryCatalogService::options($pdo, false) as $code => $label) {
            $options[CountryNormalizer::normalize($code)] = $label;
        }
        $options['XI'] = 'Nordirland (XI)';
        foreach ($excluded as $code) { $options[$code] ??= $code; }
        $counts = [];
        $stmt = $pdo->query("SELECT c.uid_number,c.country_code FROM customers c WHERE c.uid_number IS NOT NULL AND TRIM(c.uid_number)<>'' AND ".MonthlyVatCustomerPolicyService::customerCondition($pdo));
        while ($customer = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $code = self::country($customer);
            if (preg_match('/^[A-Z]{2}$/D', $code)) {
                $options[$code] ??= $code;
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }
        uasort($options, static fn(string $a, string $b): int => strnatcasecmp(
            strtr($a, ['Ä'=>'A','Ö'=>'O','Ü'=>'U','ä'=>'a','ö'=>'o','ü'=>'u']),
            strtr($b, ['Ä'=>'A','Ö'=>'O','Ü'=>'U','ä'=>'a','ö'=>'o','ü'=>'u'])
        ));
        return ['excluded'=>$excluded, 'options'=>$options, 'counts'=>$counts, 'eu'=>self::EU_COUNTRIES];
    }
}
