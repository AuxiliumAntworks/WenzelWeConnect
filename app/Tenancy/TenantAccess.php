<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;

/**
 * Membership/global Sysadmin gate; does not replace authentication, module availability or
 * tenant-scoped queries.
 */
final class TenantAccess
{
    /** Trusted aliases u/m/t shared by standalone and query-embedded membership checks. */
    public const ACTIVE_MEMBERSHIP_SQL = "u.status='active' AND m.status='active' AND t.access_enabled=1";
    public const ACTIVE_ACCESS_SQL = "u.status='active' AND t.access_enabled=1 AND (m.status='active' OR ".\App\Auth\SysadminAccess::USER_SQL.")";
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array{id:int,code:string,name:string}> */
    public function availableForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $statement = $this->pdo->prepare(
            "SELECT t.id,t.code,t.name FROM users u JOIN app_tenants t ON t.access_enabled=1
             LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
             WHERE u.id=:user_id AND ".self::ACTIVE_ACCESS_SQL." ORDER BY t.code"
        );
        $statement->execute(['user_id' => $userId]);
        return array_map(static fn(array $row): array => [
            'id' => (int)$row['id'], 'code' => $row['code'], 'name' => $row['name'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Explicit request/form tenant; no session/default/provider inference.
     * Re-queries membership on every call so revocation is immediately observed.
     * @return array{id:int,code:string,name:string}
     */
    public function requireForUser(int $userId, int $tenantId): array
    {
        if ($tenantId > 0) {
            foreach ($this->availableForUser($userId) as $tenant) {
                if ($tenant['id'] === $tenantId) {
                    return $tenant;
                }
            }
        }
        throw new DomainException('Kein Zugriff auf diesen Mandanten.');
    }
}
