<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use DateTimeInterface;
use DateTimeImmutable;

final class CooperationNumberService
{
    public static function format(string $format, int $next, ?DateTimeInterface $date = null): string {
        $date = $date ?: new DateTimeImmutable('now');
        $format = trim($format) !== '' ? $format : 'KV{yy}-{number:5}';
        $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
            return str_pad((string)$next, max(1, min(10, (int)$m[1])), '0', STR_PAD_LEFT);
        }, $format) ?? $format;
        $out = strtr($format, [
            '{yyyy}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{yymm}' => $date->format('ym'),
            '{mm}' => $date->format('m'),
            '{number}' => str_pad((string)$next, 5, '0', STR_PAD_LEFT),
        ]);
        $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
        $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim($out)) ?? '';
        $out = preg_replace('/-+/', '-', $out) ?? $out;
        return trim($out, '-_.') ?: ('KV' . $date->format('y') . '-' . str_pad((string)$next, 5, '0', STR_PAD_LEFT));
    }

    public static function reserve(PDO $pdo, ?int $tenantId = null): string {
        if ($tenantId !== null) { return \App\Tenancy\TenantNumberService::reserve($pdo, $tenantId, 'cooperations'); }
        \App\Services\CooperationSchemaService::ensure($pdo);
        $startedTransaction = false;
        if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $startedTransaction = true; }
        try {
            $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="cooperation_number_next" LIMIT 1 FOR UPDATE');
            $rowStmt->execute();
            $next = max(1, (int)($rowStmt->fetchColumn() ?: 1));
            $format = OfferSettingStore::get($pdo, 'cooperation_number_format', 'KV{yy}-{number:5}');
            $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM cooperation_agreements WHERE agreement_number=:number');
            do {
                $candidate = \App\Services\CooperationNumberService::format($format, $next);
                $existsStmt->execute([':number' => $candidate]);
                $exists = (int)$existsStmt->fetchColumn() > 0;
                if ($exists) { $next++; }
            } while ($exists);
            $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value, updated_at=NOW() WHERE setting_key="cooperation_number_next"')->execute([':next_value' => (string)($next + 1)]);
            if ($startedTransaction) { $pdo->commit(); }
            return $candidate;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}
