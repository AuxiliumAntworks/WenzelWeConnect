<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;

final class CustomerPhoneSearchService
{
    public static function normalize(string $value): string {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (str_starts_with($digits, '00')) { $digits = substr($digits, 2); }
        return $digits;
    }

    public static function variants(string $value): array {
        $digits = \App\Services\CustomerPhoneSearchService::normalize($value);
        if ($digits === '') { return []; }
        $variants = [$digits];
        if (str_starts_with($digits, '43') && strlen($digits) > 4) {
            $national = '0'.substr($digits, 2);
            $variants[] = $national;
            $variants[] = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) > 2) {
            $variants[] = '43'.substr($digits, 1);
            $variants[] = substr($digits, 1);
        }
        $more = [];
        foreach ($variants as $variant) {
            $len = strlen($variant);
            foreach ([1, 2, 3, 4] as $extensionLength) {
                if ($len - $extensionLength >= 7) {
                    $more[] = substr($variant, 0, -$extensionLength);
                }
            }
        }
        $variants = array_merge($variants, $more);
        return array_values(array_unique(array_filter($variants, static fn(string $v): bool => strlen($v) >= 7)));
    }

    public static function score(string $needle, string $candidate): int {
        $needleVariants = \App\Services\CustomerPhoneSearchService::variants($needle);
        $candidateVariants = \App\Services\CustomerPhoneSearchService::variants($candidate);
        if (!$needleVariants || !$candidateVariants) { return 0; }
        foreach ($needleVariants as $needleVariant) {
            foreach ($candidateVariants as $candidateVariant) {
                if ($needleVariant === $candidateVariant) { return 100; }
            }
        }
        foreach ($needleVariants as $needleVariant) {
            foreach ($candidateVariants as $candidateVariant) {
                if (str_ends_with($needleVariant, $candidateVariant) || str_ends_with($candidateVariant, $needleVariant)) { return 90; }
                $min = min(strlen($needleVariant), strlen($candidateVariant), 8);
                if ($min >= 7 && substr($needleVariant, -$min) === substr($candidateVariant, -$min)) { return 80; }
            }
        }
        return 0;
    }

    public static function search(PDO $pdo, string $phone): array {
        $needle = \App\Services\CustomerPhoneSearchService::normalize($phone);
        if ($needle === '') { return []; }
        $matches = [];
        if (DatabaseSchema::tableExists($pdo, 'customer_contacts') && DatabaseSchema::tableExists($pdo, 'customers')) {
            $cols = DatabaseSchema::columns($pdo, 'customer_contacts');
            $phoneCols = array_values(array_filter(['phone', 'mobile'], static fn(string $col): bool => isset($cols[$col])));
            if ($phoneCols) {
                $where = implode(' OR ', array_map(static fn(string $col): string => 'TRIM(COALESCE(cc.`'.$col.'`,""))<>""', $phoneCols));
                $nameSql = 'TRIM(CONCAT_WS(" ", NULLIF(cc.title,""), NULLIF(cc.first_name,""), NULLIF(cc.last_name,"")))';
                $stmt = $pdo->query('SELECT cc.id AS contact_id, cc.customer_id, '.$nameSql.' AS contact_name, c.name AS customer_name, '.implode(', ', array_map(static fn(string $col): string => 'cc.`'.$col.'` AS contact_'.$col, $phoneCols)).' FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE '.$where.' LIMIT 8000');
                foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                    foreach ($phoneCols as $col) {
                        $raw = (string)($row['contact_'.$col] ?? '');
                        $score = \App\Services\CustomerPhoneSearchService::score($needle, $raw);
                        if ($score <= 0) { continue; }
                        $matches[] = [
                            'score' => $score,
                            'customer_id' => (int)$row['customer_id'],
                            'customer_name' => (string)($row['customer_name'] ?? ''),
                            'contact_name' => trim((string)($row['contact_name'] ?? '')),
                            'phone' => $raw,
                            'source' => $col === 'mobile' ? 'Mobil Ansprechpartner' : 'Telefon Ansprechpartner',
                        ];
                    }
                }
            }
        }
        if (DatabaseSchema::tableExists($pdo, 'customers')) {
            $cols = DatabaseSchema::columns($pdo, 'customers');
            $phoneCols = array_values(array_filter(['phone'], static fn(string $col): bool => isset($cols[$col])));
            if ($phoneCols) {
                $where = implode(' OR ', array_map(static fn(string $col): string => 'TRIM(COALESCE(c.`'.$col.'`,""))<>""', $phoneCols));
                $stmt = $pdo->query('SELECT c.id AS customer_id, c.name AS customer_name, '.implode(', ', array_map(static fn(string $col): string => 'c.`'.$col.'` AS customer_'.$col, $phoneCols)).' FROM customers c WHERE '.$where.' LIMIT 8000');
                foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                    foreach ($phoneCols as $col) {
                        $raw = (string)($row['customer_'.$col] ?? '');
                        $score = \App\Services\CustomerPhoneSearchService::score($needle, $raw);
                        if ($score <= 0) { continue; }
                        $matches[] = [
                            'score' => $score,
                            'customer_id' => (int)$row['customer_id'],
                            'customer_name' => (string)($row['customer_name'] ?? ''),
                            'contact_name' => '',
                            'phone' => $raw,
                            'source' => 'Telefon Kunde',
                        ];
                    }
                }
            }
        }
        usort($matches, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strnatcasecmp((string)$a['customer_name'], (string)$b['customer_name']));
        $seen = [];
        $unique = [];
        foreach ($matches as $match) {
            $key = (int)$match['customer_id'].'|'.\App\Services\CustomerPhoneSearchService::normalize((string)$match['phone']);
            if (isset($seen[$key])) { continue; }
            $seen[$key] = true;
            $unique[] = $match;
        }
        return $unique;
    }
}
