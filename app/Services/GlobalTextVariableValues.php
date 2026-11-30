<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Nutzerentscheidungen GM-5 (29./30.11.2026, Migration 572): values of the own text variables per tenant – own value before
 * the base value (scope 0); an empty own value falls back to the base value. Definitions stay shared (GM-1).
 * Before migration 572 the previous behaviour applies: the stored values for the legacy owner, no values for other tenants.
 */
final class GlobalTextVariableValues
{
    public const BASE = 0;

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'global_text_variables')
            && DatabaseSchema::cachedTableExists($pdo, 'global_text_variable_values');
    }

    /** @return array<string,string> effective plain values of the active variables for one tenant (key without braces). */
    public static function forTenant(PDO $pdo, int $tenant, int $limit = 500): array
    {
        if (!DatabaseSchema::cachedTableExists($pdo, 'global_text_variables')) return [];
        // Without tenancy (no tenant resolvable) or before migration 572: the stored values as before – for the legacy owner
        // respectively for installations without tenants; other tenants get no values.
        if ($tenant < 1 || !DatabaseSchema::cachedTableExists($pdo, 'global_text_variable_values')) {
            if ($tenant >= 1 && $tenant !== self::legacyTenant($pdo)) return [];
            $rows = $pdo->query('SELECT variable_key, variable_value own_value, NULL base_value FROM global_text_variables WHERE is_active=1 ORDER BY sort_order, variable_key LIMIT '.(int)($limit + 1))->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $s = $pdo->prepare('SELECT v.variable_key, own.variable_value own_value, base.variable_value base_value FROM global_text_variables v
                LEFT JOIN global_text_variable_values own ON own.variable_id=v.id AND own.scope_id=?
                LEFT JOIN global_text_variable_values base ON base.variable_id=v.id AND base.scope_id=0
                WHERE v.is_active=1 ORDER BY v.sort_order, v.variable_key LIMIT '.(int)($limit + 1));
            $s->execute([$tenant]);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        }
        if (count($rows) > $limit) throw new \DomainException('Zu viele globale Textvariablen.');
        $values = [];
        foreach ($rows as $row) {
            $key = trim((string)($row['variable_key'] ?? ''));
            if ($key === '' || array_key_exists($key, $values)) continue;
            $own = OfferTextVariableService::globalPlainValue($row['own_value'] ?? '');
            $values[$key] = $own !== '' ? $own : OfferTextVariableService::globalPlainValue($row['base_value'] ?? '');
        }
        return $values;
    }

    /** @return array<int,string> stored plain values of one scope (0 = base) by variable id, for the maintenance page. */
    public static function forScope(PDO $pdo, int $scope): array
    {
        if (!self::ready($pdo)) return [];
        $s = $pdo->prepare('SELECT variable_id, variable_value FROM global_text_variable_values WHERE scope_id=?');
        $s->execute([$scope]);
        $values = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $values[(int)$row['variable_id']] = OfferTextVariableService::globalPlainValue($row['variable_value'] ?? '');
        return $values;
    }

    public static function save(PDO $pdo, int $variableId, int $scope, string $value, ?int $actor): void
    {
        if (!self::ready($pdo) || $variableId < 1 || $scope < 0) return;
        $pdo->prepare('INSERT INTO global_text_variable_values (variable_id, scope_id, variable_value, updated_by) VALUES (:variable, :scope, :value, :actor)
            ON DUPLICATE KEY UPDATE variable_value=VALUES(variable_value), updated_by=VALUES(updated_by)')
            ->execute([':variable'=>$variableId, ':scope'=>$scope, ':value'=>$value, ':actor'=>$actor]);
    }

    /** Tenant of the current text: explicit mail/template tenant, otherwise the working tenant, otherwise the legacy owner. */
    public static function currentTenant(PDO $pdo): int
    {
        $tenant = TenantMailTemplateStore::explicitTenant($pdo) ?? (int)(\App\Tenancy\TenantRequestContext::current()['tenant'] ?? 0);
        return $tenant > 0 ? $tenant : self::legacyTenant($pdo);
    }

    private static function legacyTenant(PDO $pdo): int
    {
        try { return \App\Tenancy\TenantLegacyOwner::id($pdo); } catch (\Throwable) { return 0; }
    }
}
