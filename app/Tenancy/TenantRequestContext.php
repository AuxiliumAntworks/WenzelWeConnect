<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{Database,DatabaseSchema};

/**
 * Current workspace tenant, legacy owner and released business areas, determined once per request.
 * No context (null) for CLI, anonymous requests, disabled workspace UI or missing schema: callers keep
 * their previous behaviour. Never cached beyond the request, so a block takes effect immediately.
 */
final class TenantRequestContext
{
    private static ?array $memo = null;
    private static bool $resolved = false;

    /** @return array{tenant:int,name:string,legacy_owner:bool,areas:array<string,bool>}|null */
    public static function current(): ?array
    {
        if (self::$resolved) return self::$memo;
        self::$resolved = true;
        if (PHP_SAPI === 'cli' || !TenantWorkspace::enabled()) return self::$memo = null;
        $user = \App\Auth\Auth::user();
        $pdo = Database::optionalPdo();
        if (!$user || $pdo === null || !DatabaseSchema::tableExists($pdo, 'tenant_area_releases') || !DatabaseSchema::tableExists($pdo, 'tenant_operation_primary')) return self::$memo = null;
        $state = (new TenantWorkspace($pdo))->state((int)$user['id'], $_SESSION);
        if (!$state['current']) return self::$memo = null;
        $tenant = (int)$state['current']['id'];
        // Legacy owner and released areas in one statement.
        $s = $pdo->prepare("SELECT (SELECT tenant_id FROM tenant_operation_primary WHERE id=1) primary_tenant,
            (SELECT GROUP_CONCAT(area) FROM tenant_area_releases WHERE tenant_id=? AND is_released=1) released");
        $s->execute([$tenant]);
        $row = $s->fetch(\PDO::FETCH_ASSOC) ?: [];
        $primary = (int)($row['primary_tenant'] ?? 0);
        $areas = array_fill_keys(array_keys(TenantAreaReleases::AREAS), false);
        foreach (explode(',', (string)($row['released'] ?? '')) as $area) if (isset($areas[$area])) $areas[$area] = true;
        return self::$memo = ['tenant'=>$tenant, 'name'=>(string)$state['current']['name'], 'legacy_owner'=>$tenant === $primary, 'areas'=>$areas];
    }

    /** null = no tenant context (previous behaviour applies); true/false = area released for the current tenant. */
    public static function released(string $area): ?bool
    {
        $context = self::current();
        return $context === null ? null : ($context['areas'][$area] ?? false);
    }

    /** Tests and long-running processes that switch identity within one process. */
    public static function reset(?array $context = null, bool $resolved = false): void
    {
        self::$memo = $context;
        self::$resolved = $resolved;
    }
}
