<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use DateTimeImmutable;
use DateTimeInterface;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class CustomerNumberService
{
    public static function preview(PDO $pdo, string $format = '', ?int $next = null, ?DateTimeInterface $date = null): string {
        $date = $date ?: new DateTimeImmutable('now');
        $prefix = trim((string)OfferSettingStore::get($pdo, 'customer_number_prefix', 'K'));
        if ($format === '') {
            $format = (string)OfferSettingStore::get($pdo, 'customer_number_format', 'K{number:5}');
        }
        if ($next === null) {
            $next = max(1, (int)OfferSettingStore::get($pdo, 'customer_number_next', '1'));
        }
        $defaultDigits = max(1, min(10, (int)OfferSettingStore::get($pdo, 'customer_number_digits', '5')));

        $out = (string)$format;
        $out = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
            $digits = max(1, min(10, (int)$m[1]));
            return str_pad((string)$next, $digits, '0', STR_PAD_LEFT);
        }, $out) ?? $out;

        $number = str_pad((string)$next, $defaultDigits, '0', STR_PAD_LEFT);
        $replacements = [
            '{prefix}' => $prefix,
            '{yyyy}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{yymm}' => $date->format('ym'),
            '{mm}' => $date->format('m'),
            '{number}' => $number,
        ];
        $out = strtr($out, $replacements);
        $out = str_replace(['yymm','yyyy','yy','mm'], [$date->format('ym'),$date->format('Y'),$date->format('y'),$date->format('m')], $out);
        $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
        $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim((string)$out)) ?? '';
        $out = preg_replace('/-+/', '-', $out) ?? $out;
        return trim((string)$out, '-_.') ?: ($prefix . $number);
    }

    public static function resolveCreated(PDO $pdo, int $lastInsertId, string $customerNumber = '', string $customerName = ''): int {
        if (!DatabaseSchema::tableExists($pdo, 'customers')) { return 0; }
        $cols = DatabaseSchema::columns($pdo, 'customers');

        $customerNumber = trim($customerNumber);
        if ($customerNumber !== '' && isset($cols['main_customer_number']) && isset($cols['id'])) {
            try {
                $stmt = $pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:number ORDER BY id DESC LIMIT 1');
                $stmt->execute([':number'=>$customerNumber]);
                $id = (int)$stmt->fetchColumn();
                if ($id > 0) { return $id; }
            } catch (Throwable $e) { error_log('Resolve customer id by number failed: '.$e->getMessage()); }
        }

        if ($lastInsertId > 0 && isset($cols['id'])) {
            try {
                $stmt = $pdo->prepare('SELECT id FROM customers WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$lastInsertId]);
                $id = (int)$stmt->fetchColumn();
                if ($id > 0) { return $id; }
            } catch (Throwable $e) { error_log('Resolve customer id by lastInsertId failed: '.$e->getMessage()); }
        }

        $customerName = trim($customerName);
        if ($customerName !== '' && isset($cols['name']) && isset($cols['id'])) {
            try {
                $order = isset($cols['created_at']) ? ' ORDER BY created_at DESC, id DESC' : ' ORDER BY id DESC';
                $stmt = $pdo->prepare('SELECT id FROM customers WHERE name=:name'.$order.' LIMIT 1');
                $stmt->execute([':name'=>$customerName]);
                $id = (int)$stmt->fetchColumn();
                if ($id > 0) { return $id; }
            } catch (Throwable $e) { error_log('Resolve customer id by name failed: '.$e->getMessage()); }
        }

        return 0;
    }

    public static function ensureDefaults(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { return; }
        $defaults = [
            ['customer_number_prefix', 'K', 'text', 'Kundennummer Präfix', 'Präfix für automatisch vergebene Kundennummern.'],
            ['customer_number_format', 'K{number:5}', 'text', 'Format der Kundennummer', 'Variablen: {prefix}, {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}. Beispiel: K{number:5} = K00003.'],
            ['customer_number_digits', '5', 'number', 'Stellen der Kundennummer', 'Anzahl Stellen für {number}.'],
            ['customer_number_next', '1', 'number', 'Nächste Kundennummer', 'Nächste laufende Kundennummer.'],
        ];
        foreach ($defaults as [$k,$v,$t,$l,$d]) {
            \App\Services\OfferSettingStore::ensure($pdo, $k, $v, $t, $l, $d);
        }
    }

    public static function format(PDO $pdo, string $format, int $next, ?DateTimeInterface $date = null): string {
        $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
            $d = max(1, min(10, (int)$m[1]));
            return str_pad((string)$next, $d, '0', STR_PAD_LEFT);
        }, $format) ?? $format;
        return \App\Services\CustomerNumberService::preview($pdo, $format, $next, $date);
    }

    public static function exists(PDO $pdo, string $number, int $excludeId = 0): bool {
        $number = trim($number);
        if ($number === '' || !DatabaseSchema::tableExists($pdo, 'customers')) { return false; }
        $cols = DatabaseSchema::columns($pdo, 'customers');
        if (!isset($cols['main_customer_number'])) { return false; }
        try {
            if ($excludeId > 0 && isset($cols['id'])) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number AND id<>:id');
                $stmt->execute([':number'=>$number, ':id'=>$excludeId]);
            } else {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number');
                $stmt->execute([':number'=>$number]);
            }
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            error_log('Customer number duplicate check failed: '.$e->getMessage());
            return false;
        }
    }

    public static function reserveUnique(PDO $pdo, ?int $tenantId = null): string {
        if ($tenantId !== null) { return self::reserve($pdo, $tenantId); }
        $candidate = \App\Services\CustomerNumberService::reserve($pdo);
        if ($candidate !== '' && !\App\Services\CustomerNumberService::exists($pdo, $candidate)) { return $candidate; }
        for ($i = 0; $i < 50; $i++) {
            $candidate = 'K' . date('ymdHis') . ($i > 0 ? '-' . $i : '');
            if (!\App\Services\CustomerNumberService::exists($pdo, $candidate)) { return $candidate; }
        }
        return 'K' . bin2hex(random_bytes(5));
    }

    public static function reserve(PDO $pdo, ?int $tenantId = null): string {
        if ($tenantId !== null) { return \App\Tenancy\TenantNumberService::reserve($pdo, $tenantId, 'customers'); }
        try { \App\Services\CustomerNumberService::ensureDefaults($pdo); } catch (Throwable $e) { error_log('Customer numbering defaults failed: '.$e->getMessage()); }
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) {
            return 'K' . date('ymdHis');
        }

        $startedTransaction = false;
        try {
            $cols = DatabaseSchema::columns($pdo, 'offer_settings');
            if (!isset($cols['setting_key']) || !isset($cols['setting_value'])) {
                return 'K' . date('ymdHis');
            }
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $startedTransaction = true;
            }
            $activeSql = isset($cols['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
            $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="customer_number_next"' . $activeSql . ' LIMIT 1 FOR UPDATE');
            $rowStmt->execute();
            $rawNext = $rowStmt->fetchColumn();
            if ($rawNext === false || $rawNext === null || (string)$rawNext === '') {
                $next = 1;
                \App\Services\OfferSettingStore::ensure($pdo, 'customer_number_next', '1', 'number', 'Nächste Kundennummer', 'Nächste laufende Kundennummer.');
            } else {
                $next = max(1, (int)$rawNext);
            }

            $format = OfferSettingStore::get($pdo, 'customer_number_format', 'K{number:5}');
            $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:customer_number');
            do {
                $candidate = \App\Services\CustomerNumberService::format($pdo, $format, $next);
                $existsStmt->execute([':customer_number'=>$candidate]);
                $exists = (int)$existsStmt->fetchColumn() > 0;
                if ($exists) { $next++; }
            } while ($exists);

            $setUpdated = isset($cols['updated_at']) ? ', updated_at=NOW()' : '';
            $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value' . $setUpdated . ' WHERE setting_key="customer_number_next"')->execute([':next_value'=>(string)($next + 1)]);
            if ($startedTransaction) { $pdo->commit(); }
            return $candidate;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Customer number reserve failed: '.$e->getMessage());
            return 'K' . date('ymdHis');
        }
    }
}
