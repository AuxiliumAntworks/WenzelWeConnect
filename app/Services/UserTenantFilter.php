<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Filter "Mandant" of the user list /system/users (user request 09.11.2026). A user belongs to a tenant through his
 * active membership (user_tenant_memberships.status = 'active'). The filter only narrows the list that is visible
 * anyway; it does not change who may see or manage users.
 */
final class UserTenantFilter
{
    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return DatabaseSchema::cachedTableExists($this->pdo, 'app_tenants')
            && DatabaseSchema::cachedTableExists($this->pdo, 'user_tenant_memberships');
    }

    /** @return list<array{id:int,name:string}> */
    public function options(): array
    {
        if (!$this->available()) return [];
        $rows = $this->pdo->query('SELECT id, name FROM app_tenants ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $rows);
    }

    /** Requested tenant id, or 0 when missing or not one of the options. */
    public static function selected(mixed $raw, array $options): int
    {
        $id = is_scalar($raw) ? (int)$raw : 0;
        foreach ($options as $option) if ((int)$option['id'] === $id) return $id;
        return 0;
    }

    /**
     * Column "Mandant" of the user list (user request 10.11.2026): active memberships with the tenant role names and
     * the stored login default, for all users in two queries (no query per row).
     *
     * @return array{memberships:array<int,list<array{tenant:string,roles:list<string>}>>,primary:array<int,string>}
     */
    public function assignments(): array
    {
        $result = ['memberships' => [], 'primary' => []];
        if (!$this->available()) return $result;
        $withRoles = DatabaseSchema::cachedTableExists($this->pdo, 'tenant_user_roles')
            && DatabaseSchema::cachedTableExists($this->pdo, 'tenant_roles');
        $sql = $withRoles
            ? "SELECT m.user_id, t.id AS tenant_id, t.name AS tenant_name, r.name AS role_name
                 FROM user_tenant_memberships m
                 JOIN app_tenants t ON t.id = m.tenant_id
                 LEFT JOIN tenant_user_roles ur ON ur.user_id = m.user_id AND ur.tenant_id = m.tenant_id
                 LEFT JOIN tenant_roles r ON r.id = ur.role_id AND r.tenant_id = m.tenant_id
                WHERE m.status = 'active'
                ORDER BY m.user_id, t.name, t.id, r.name"
            : "SELECT m.user_id, t.id AS tenant_id, t.name AS tenant_name, NULL AS role_name
                 FROM user_tenant_memberships m
                 JOIN app_tenants t ON t.id = m.tenant_id
                WHERE m.status = 'active'
                ORDER BY m.user_id, t.name, t.id";
        $grouped = [];
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $user = (int)$row['user_id']; $tenant = (int)$row['tenant_id'];
            $grouped[$user][$tenant] ??= ['tenant' => (string)$row['tenant_name'], 'roles' => []];
            $role = trim((string)($row['role_name'] ?? ''));
            if ($role !== '') $grouped[$user][$tenant]['roles'][] = $role;
        }
        foreach ($grouped as $user => $tenants) $result['memberships'][$user] = array_values($tenants);
        if (DatabaseSchema::cachedTableExists($this->pdo, 'user_tenant_preferences')) {
            $rows = $this->pdo->query('SELECT p.user_id, t.name FROM user_tenant_preferences p JOIN app_tenants t ON t.id = p.primary_tenant_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) $result['primary'][(int)$row['user_id']] = (string)$row['name'];
        }
        return $result;
    }

    /** @return array<int,true> user ids with an active membership in the tenant */
    public function userIds(int $tenant): array
    {
        if ($tenant < 1 || !$this->available()) return [];
        $s = $this->pdo->prepare("SELECT user_id FROM user_tenant_memberships WHERE tenant_id = ? AND status = 'active'");
        $s->execute([$tenant]);
        $ids = [];
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) $ids[(int)$id] = true;
        return $ids;
    }
}
