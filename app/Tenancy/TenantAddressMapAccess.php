<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Current customer data and independent map action rights, including technical release gates. */
final class TenantAddressMapAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public function resolve(int $actor, int $tenant, string $action): ActionPermissionDecision
    {
        return $this->resolveCustomerScope($actor, $tenant, $action, TenantAddressMapActionCatalog::requiredLevel($action));
    }

    /** Shared decision for every action stored in the tenant scope 'customers' (map and customer catalogs). */
    public function resolveCustomerScope(int $actor, int $tenant, string $action, AccessLevel $required): ActionPermissionDecision
    {
        $denied = static fn() => new ActionPermissionDecision($action, false, $required,
            AccessLevel::None, false, null, [], false, 'scope_unavailable');
        if (min($actor, $tenant) < 1) return $denied();
        $q = $this->pdo->prepare("SELECT r.id role_id,r.code role_code,r.name role_name,
                dp.access_level data_level,du.access_level data_override,
                ap.is_allowed action_allowed,ao.is_allowed action_override,
                ".SysadminAccess::USER_SQL." is_sysadmin
            FROM users u JOIN app_tenants t ON t.id=:tenant
            LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
            JOIN tenant_workspace_releases wr ON wr.tenant_id=t.id AND wr.is_ready=1
            JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code='customers' AND s.is_enabled=1
            JOIN tenant_action_policies policy ON policy.tenant_id=s.tenant_id AND policy.scope_code=s.scope_code AND policy.is_enabled=1
            LEFT JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
            LEFT JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id
            LEFT JOIN tenant_role_permissions dp ON dp.tenant_id=r.tenant_id AND dp.role_id=r.id AND dp.scope_code=s.scope_code
            LEFT JOIN tenant_user_permission_overrides du ON du.tenant_id=m.tenant_id AND du.user_id=m.user_id AND du.scope_code=s.scope_code
            LEFT JOIN tenant_role_action_permissions ap ON ap.tenant_id=r.tenant_id AND ap.role_id=r.id AND ap.scope_code=s.scope_code AND ap.action_code=:role_action
            LEFT JOIN tenant_user_action_overrides ao ON ao.tenant_id=m.tenant_id AND ao.user_id=m.user_id AND ao.scope_code=s.scope_code AND ao.action_code=:user_action
            WHERE u.id=:actor AND ".TenantAccess::ACTIVE_ACCESS_SQL." ORDER BY r.id");
        $q->execute([':actor'=>$actor, ':tenant'=>$tenant, ':role_action'=>$action, ':user_action'=>$action]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return $denied();
        if ((bool)$rows[0]['is_sysadmin']) {
            return new ActionPermissionDecision($action, true, $required, AccessLevel::Write,
                true, null, [], true, 'sysadmin');
        }
        $level = 0; $allowed = false; $sources = [];
        foreach ($rows as $row) {
            $level = max($level, (int)($row['data_level'] ?? 0));
            $allowed = $allowed || (int)($row['action_allowed'] ?? 0) === 1;
            if ($row['role_id'] !== null) $sources[] = ['id'=>(int)$row['role_id'],
                'code'=>$row['role_code'], 'name'=>$row['role_name'],
                'dataLevel'=>$row['data_level'] === null ? null : AccessLevel::from((int)$row['data_level']),
                'actionAllowed'=>$row['action_allowed'] === null ? null : (bool)$row['action_allowed']];
        }
        $data = AccessLevel::from((int)($rows[0]['data_override'] ?? $level));
        $override = $rows[0]['action_override'] === null ? null : (bool)$rows[0]['action_override'];
        $granted = ($override ?? $allowed) && $data->value >= $required->value;
        $reason = $override === false ? 'personal_denial' : (!($override ?? $allowed)
            ? 'action_not_granted' : ($data->value < $required->value ? 'insufficient_data_level' : 'permission_granted'));
        return new ActionPermissionDecision($action, true, $required, $data, $allowed, $override, $sources, $granted, $reason);
    }

    public function require(int $actor, int $tenant, string $action): void
    {
        if (!$this->resolve($actor, $tenant, $action)->permissionGranted) {
            throw new DomainException('Kartenaktion im Mandanten nicht freigegeben.');
        }
    }
}
