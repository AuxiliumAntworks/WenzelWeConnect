<?php
declare(strict_types=1);

namespace App\Tenancy;

use InvalidArgumentException;
use PDO;

/** Global Sysadmin authority or tenant member permissions, with live availability gates. */
final class TenantPermissionResolver
{
    public function __construct(private readonly PDO $pdo) {}

    public function resolve(int $userId, int $tenantId, string $scope): PermissionDecision
    {
        if (!preg_match('/\A[a-z][a-z0-9_.-]{0,99}\z/D', $scope)) {
            throw new InvalidArgumentException('Ungültiger Berechtigungsumfang.');
        }
        if ($userId <= 0 || $tenantId <= 0) {
            return $this->denied();
        }
        // Read authority, gates and grants in the same snapshot as the decision.
        $statement = $this->pdo->prepare(
            "SELECT r.id AS role_id,r.code AS role_code,r.name AS role_name,
                    p.access_level AS role_level,o.access_level AS override_level,
                    ".\App\Auth\SysadminAccess::USER_SQL." AS is_sysadmin
             FROM users u JOIN app_tenants t ON t.id=:tenant_id AND t.access_enabled=1
             LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
             JOIN tenant_permission_scopes s ON s.tenant_id=t.id
                  AND s.scope_code=:scope AND s.is_enabled=1
             LEFT JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
             LEFT JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id
             LEFT JOIN tenant_role_permissions p ON p.tenant_id=r.tenant_id
                  AND p.role_id=r.id AND p.scope_code=s.scope_code
             LEFT JOIN tenant_user_permission_overrides o ON o.user_id=m.user_id
                  AND o.tenant_id=m.tenant_id AND o.scope_code=s.scope_code
             WHERE u.id=:user_id AND ".TenantAccess::ACTIVE_ACCESS_SQL."
             ORDER BY r.id"
        );
        $statement->execute(['scope'=>$scope, 'user_id'=>$userId, 'tenant_id'=>$tenantId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return $this->denied();
        }
        if((bool)$rows[0]['is_sysadmin']) {
            return new PermissionDecision(AccessLevel::Write,null,AccessLevel::Write,[],true);
        }
        $roleDefault = AccessLevel::None;
        $sources = [];
        foreach ($rows as $row) {
            if ($row['role_level'] === null) {
                continue;
            }
            $level = AccessLevel::from((int)$row['role_level']);
            if ($level->value > $roleDefault->value) {
                $roleDefault = $level;
            }
            $sources[] = ['id'=>(int)$row['role_id'], 'code'=>$row['role_code'],
                'name'=>$row['role_name'], 'level'=>$level];
        }
        $override = $rows[0]['override_level'] === null
            ? null : AccessLevel::from((int)$rows[0]['override_level']);
        return new PermissionDecision($roleDefault, $override, $override ?? $roleDefault, $sources, true);
    }

    private function denied(): PermissionDecision
    {
        return new PermissionDecision(AccessLevel::None, null, AccessLevel::None, [], false);
    }
}
