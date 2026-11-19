<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Core\Env;
use PDO;

/**
 * Tenant scope of revenue data (user decisions 19.11.2026). One rule for module, booking details, mapping lists,
 * file check and customer page:
 * - switch TENANT_REVENUE_READS off: previous behaviour (all bookings, route permission revenue.view only);
 * - area "revenue" released for the current tenant: only its bookings and only with the tenant read right
 *   "revenue" (TenantScopeReadFilter; active global Sysadmin always), checked in the same SQL statement;
 * - not released, current tenant is the legacy owner (or no workspace context): previous path restricted to the
 *   legacy owner's bookings;
 * - otherwise no access.
 * Evaluated live per request; no caching beyond the request.
 */
final class TenantRevenueAccess
{
    public const SWITCH = 'TENANT_REVENUE_READS';
    public const AREA = 'revenue';
    public const DENIED = 'Der Bereich Umsätze ist für den aktuellen Mandanten nicht freigeschaltet oder Ihnen nicht freigegeben.';

    public static function switchOn(): bool
    {
        return Env::get(self::SWITCH) === '1';
    }

    /**
     * @param ?array $context TenantRequestContext::current() shape; null = no workspace context
     * @return array{mode:string,tenant:?int,where:string,params:array<string,int|string>,right?:array}
     *   mode: all | tenant | legacy | none. "where" references the alias and uses only uniquely named placeholders.
     */
    public static function scope(PDO $pdo, int $actor, ?array $context, string $alias = 'rf'): array
    {
        if (!preg_match('/^[a-z_]+$/D', $alias)) throw new \InvalidArgumentException('Invalid SQL alias');
        if (!self::switchOn()) return ['mode'=>'all', 'tenant'=>null, 'where'=>'1=1', 'params'=>[]];
        // Fail closed when the switch is on but migration 524 is missing.
        if (!DatabaseSchema::cachedHasColumn($pdo, 'revenue_facts', 'tenant_id')) return self::none();
        if ($context !== null && !empty($context['areas'][self::AREA])) {
            $tenant = (int)$context['tenant'];
            $filter = TenantScopeReadFilter::forUser($actor, $tenant, self::AREA, 'revenue_');
            return ['mode'=>'tenant', 'tenant'=>$tenant,
                'where'=>'('.$alias.'.tenant_id=:revenue_scope_tenant AND '.$filter['where'].')',
                'params'=>[':revenue_scope_tenant'=>$tenant] + $filter['params'], 'right'=>$filter];
        }
        $legacy = self::legacyOwner($pdo);
        $isLegacy = $legacy > 0 && ($context === null || (int)$context['tenant'] === $legacy);
        if (!$isLegacy) return self::none();
        return ['mode'=>'legacy', 'tenant'=>$legacy, 'where'=>$alias.'.tenant_id=:revenue_scope_tenant', 'params'=>[':revenue_scope_tenant'=>$legacy]];
    }

    /** Scope for the current web request. */
    public static function current(PDO $pdo, string $alias = 'rf'): array
    {
        $actor = (int)(\App\Auth\Auth::user()['id'] ?? 0);
        return self::scope($pdo, $actor, TenantRequestContext::current(), $alias);
    }

    /** Whether the scope grants access at all (tenant right evaluated live, independent of data volume). */
    public static function allows(PDO $pdo, array $scope): bool
    {
        if ($scope['mode'] === 'none') return false;
        if ($scope['mode'] !== 'tenant') return true;
        $s = $pdo->prepare('SELECT '.$scope['right']['where']);
        $s->execute($scope['right']['params']);
        return (bool)$s->fetchColumn();
    }

    /** Area released for the given tenant and switch on (customer page tenant path). */
    public static function releasedFor(PDO $pdo, int $tenant): bool
    {
        if (!self::switchOn() || !DatabaseSchema::cachedHasColumn($pdo, 'revenue_facts', 'tenant_id')) return false;
        $s = $pdo->prepare("SELECT 1 FROM tenant_area_releases WHERE tenant_id=? AND area='revenue' AND is_released=1");
        $s->execute([$tenant]);
        return (bool)$s->fetchColumn();
    }

    private static function legacyOwner(PDO $pdo): int
    {
        if (!DatabaseSchema::cachedTableExists($pdo, 'tenant_operation_primary')) return 0;
        return (int)($pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn() ?: 0);
    }

    private static function none(): array
    {
        return ['mode'=>'none', 'tenant'=>null, 'where'=>'1=0', 'params'=>[]];
    }
}
