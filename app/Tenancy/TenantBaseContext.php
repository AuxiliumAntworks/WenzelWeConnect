<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Http\TenantAreaBoundary;
use PDO;

/**
 * Grundmandant-Kontext „Verwaltung“ (Nutzerentscheidungen 30.11.2026, Konzept
 * _docs/mandantenfaehigkeit/grundmandant-kontext-verwaltung-2026-11-30.md, Paket ZM-2a):
 * a workspace choice without a real tenant for the global administration (route group A). Selectable on every domain on
 * which the legacy owner is selectable, by users with administration rights; switched by TENANT_BASE_CONTEXT (default off).
 * The legacy owner context keeps the administration in parallel until a later cut-off date.
 */
final class TenantBaseContext
{
    /** Session value of tenant_workspace.tenant for this context (real tenant ids are positive, 0 = no choice). */
    public const SESSION_TENANT = -1;
    public const NAME = 'Verwaltung';
    public const SHORT = 'ADM';
    /** Start page: settings overview (Nutzerentscheidung 30.11.2026). */
    public const START = '/system/settings/offers';
    /** Route group A (administration) by path prefix; only paths outside a business area (TenantAreaBoundary::area). */
    private const ADMIN_PREFIXES = [
        '/system/users', '/system/roles', '/system/settings', '/system/system', '/system/networks', '/system/vat-checks',
        '/system/tenant-actions', '/system/tenant-offer-settings', '/system/tenant-offers', '/system/tenant-permissions',
        '/system/tenant-role-actions',
    ];
    private const ADMIN_PATHS = [
        '/system/news/manage', '/system/news/edit', '/system/news/save', '/system/news/image-upload',
        '/system/dashboard/monthly-vat-progress', '/system/tools/structure-check',
    ];
    /** Role permissions of route group A; together with superadmin/sysadmin they make a user eligible. */
    public const PERMISSIONS = [
        'budget.manage', 'customer_tags.manage', 'logging.view', 'networks.manage', 'offers.blocks', 'offers.mail',
        'offers.tariffs', 'offers.templates', 'settings.dashboard', 'settings.design', 'settings.edit', 'settings.mail',
        'settings.manage', 'settings.signatures', 'settings.view', 'system.view', 'users.manage',
    ];

    public static function enabled(): bool
    {
        return Env::get('TENANT_BASE_CONTEXT') === '1';
    }

    /** Route group A, the shared „G“ catalogues or the start page. Other paths of a business area never belong to this context. */
    public static function adminPath(string $path): bool
    {
        $path = (string)(parse_url($path, PHP_URL_PATH) ?: $path);
        $path = $path === '/' ? '/' : rtrim($path, '/');
        if ($path === self::START) return true;
        // ZM-2c (Nutzerentscheidung 30.11.2026): the shared catalogues with badge „G“ (TenantBaseCatalog) are reachable too.
        if (TenantBaseCatalog::isCatalog($path)) return true;
        if (TenantAreaBoundary::area($path) !== null) return false;
        if (in_array($path, self::ADMIN_PATHS, true)) return true;
        foreach (self::ADMIN_PREFIXES as $prefix) if ($path === $prefix || str_starts_with($path, $prefix.'/')) return true;
        return false;
    }

    /** Active account with superadmin/sysadmin role or at least one role permission of route group A (same rule as Auth::can). */
    public static function eligible(PDO $pdo, int $actor, bool $lock = false): bool
    {
        if ($actor <= 0) return false;
        $permissions = implode(',', array_fill(0, count(self::PERMISSIONS), '?'));
        $s = $pdo->prepare("SELECT u.id FROM users u WHERE u.id=? AND u.status='active' AND (
            EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id
                AND (LOWER(r.code) IN ('superadmin','sysadmin') OR LOWER(r.name) IN ('superadmin','sysadmin')))
            OR EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id
                JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND p.code IN ($permissions)))".($lock ? ' FOR UPDATE' : ''));
        $s->execute([$actor, ...self::PERMISSIONS]);
        return (bool)$s->fetchColumn();
    }

    /**
     * ZM-2b (Nutzerentscheidung 30.11.2026): pages that limit a superadmin to the working tenant (mail log, change log,
     * reassign records, impersonation). Outside Verwaltung unchanged: the working tenant (0 = none). In Verwaltung the
     * page offers a tab per tenant in which the actor is an active member; a requested tenant outside these tabs yields 0
     * (nothing visible or changeable), no request selects the first tab.
     * @return array{tenant:int,tabs:array<int,string>}
     */
    public static function pageTenant(PDO $pdo, int $actor, mixed $requested = null): array
    {
        $context = TenantRequestContext::current();
        if (empty($context['base'])) return ['tenant'=>(int)($context['tenant'] ?? 0), 'tabs'=>[]];
        $s = $pdo->prepare("SELECT t.id,t.name FROM user_tenant_memberships m JOIN app_tenants t ON t.id=m.tenant_id AND t.access_enabled=1
            WHERE m.user_id=? AND m.status='active' ORDER BY t.id");
        $s->execute([$actor]);
        $tabs = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $tabs[(int)$row['id']] = (string)$row['name'];
        if ($requested === null || $requested === '') return ['tenant'=>(int)(array_key_first($tabs) ?? 0), 'tabs'=>$tabs];
        $tenant = is_scalar($requested) && ctype_digit((string)$requested) ? (int)$requested : 0;
        return ['tenant'=>isset($tabs[$tenant]) ? $tenant : 0, 'tabs'=>$tabs];
    }

    /** The context array of TenantRequestContext::current() for this choice. */
    public static function requestContext(): array
    {
        return ['tenant'=>0, 'name'=>self::NAME, 'legacy_owner'=>false, 'base'=>true,
            'areas'=>array_fill_keys(array_keys(TenantAreaReleases::AREAS), false)];
    }
}
