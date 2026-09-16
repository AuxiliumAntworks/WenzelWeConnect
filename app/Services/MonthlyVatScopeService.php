<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** A run keeps its original countries and recipients even when its plan is edited. */
final class MonthlyVatScopeService
{
    public static function label(array $run): string
    {
        return trim((string)($run['plan_name'] ?? '')) ?: 'Alle Länder';
    }

    public static function ready(PDO $pdo): bool
    {
        $columns = DatabaseSchema::columns($pdo, 'monthly_vat_check_runs');
        return isset($columns['plan_key'], $columns['plan_name'], $columns['countries_json'], $columns['report_user_ids_json'], $columns['report_extra_emails']);
    }

    /** Null is the legacy unrestricted run; an empty list is a deliberately empty plan. */
    public static function forRun(PDO $pdo, int $runId): ?array
    {
        if (!self::ready($pdo)) return null;
        $stmt = $pdo->prepare('SELECT countries_json FROM monthly_vat_check_runs WHERE id=?');
        $stmt->execute([$runId]);
        $value = $stmt->fetchColumn();
        if ($value === false) throw new RuntimeException('UID-Prüflauf wurde nicht gefunden.');
        if ($value === null) return null;
        return MonthlyVatCountryPolicyService::normalize(json_decode((string)$value, true, 512, JSON_THROW_ON_ERROR));
    }
}
