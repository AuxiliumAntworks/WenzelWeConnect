<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Local prototype backend. Actor must come from a verified login, never POST. */
final class TenantPermissionAdministration
{
    public function __construct(private readonly PDO $pdo) {}

    /** null removes an exception. Expected is the value previously displayed. */
    public function setUserOverride(int $actorId, int $tenantId, string $scope, int $userId,
        ?AccessLevel $value, ?AccessLevel $expected): bool
    {
        if ($userId <= 0 || $actorId === $userId) {
            throw new DomainException('Eigene Rechte dürfen nicht übersteuert werden.');
        }
        return $this->change($actorId, $tenantId, $scope, 'user_override', $userId, $value, $expected);
    }

    public function setRoleDefault(int $actorId, int $tenantId, string $scope, int $roleId,
        ?AccessLevel $value, ?AccessLevel $expected): bool
    {
        if ($roleId <= 0) { throw new InvalidArgumentException('Ungültige Rolle.'); }
        return $this->change($actorId, $tenantId, $scope, 'role_default', $roleId, $value, $expected);
    }

    private function change(int $actorId, int $tenantId, string $scope, string $type,
        int $subjectId, ?AccessLevel $value, ?AccessLevel $expected): bool
    {
        if ($actorId <= 0 || $tenantId <= 0 || !preg_match('/\A[a-z][a-z0-9_.-]{0,99}\z/D', $scope)) {
            throw new InvalidArgumentException('Ungültiger Verwaltungskontext.');
        }
        if ($this->pdo->inTransaction()) { throw new LogicException('Eigene Transaktion erforderlich.'); }
        $this->pdo->beginTransaction();
        try {
            // Serialize edits within this tenant, including insertion of absent overrides.
            $tenant=$this->row('SELECT id FROM app_tenants WHERE id=? AND access_enabled=1 FOR UPDATE', [$tenantId]);
            if (!$tenant) { throw new DomainException('Mandant nicht freigeschaltet.'); }
            $admin=$this->row("SELECT a.max_access_level FROM tenant_permission_administrators a
                JOIN users u ON u.id=a.user_id AND u.status='active'
                JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active'
                JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1
                WHERE a.user_id=? AND a.tenant_id=? AND a.scope_code=? FOR UPDATE", [$actorId,$tenantId,$scope]);
            if (!$admin) { throw new DomainException('Keine Verwaltungsberechtigung für diesen Bereich.'); }
            $ceiling=(int)$admin['max_access_level'];
            if ($type === 'user_override') {
                if (!$this->row("SELECT user_id FROM user_tenant_memberships WHERE user_id=? AND tenant_id=? AND status='active' FOR UPDATE", [$subjectId,$tenantId])) {
                    throw new DomainException('Keine aktive Zielmitgliedschaft.');
                }
                $table='tenant_user_permission_overrides'; $key='user_id';
            } else {
                if (!$this->row('SELECT id FROM tenant_roles WHERE id=? AND tenant_id=? FOR UPDATE', [$subjectId,$tenantId])) {
                    throw new DomainException('Rolle gehört nicht zu diesem Mandanten.');
                }
                if ($this->row('SELECT role_id FROM tenant_user_roles WHERE user_id=? AND tenant_id=? AND role_id=? FOR UPDATE', [$actorId,$tenantId,$subjectId])) {
                    throw new DomainException('Eigene Rollenstandards dürfen nicht verändert werden.');
                }
                $table='tenant_role_permissions'; $key='role_id';
            }
            $params=[$subjectId,$tenantId,$scope];
            $before=$this->row("SELECT access_level FROM $table WHERE $key=? AND tenant_id=? AND scope_code=? FOR UPDATE", $params);
            $old=$before ? AccessLevel::from((int)$before['access_level']) : null;
            if ($old !== $expected) { throw new PermissionConflict('Berechtigung wurde zwischenzeitlich geändert. Bitte neu laden.'); }
            if (($old?->value ?? 0)>$ceiling || ($value?->value ?? 0)>$ceiling) {
                throw new DomainException('Delegierter Verwaltungsumfang überschritten.');
            }
            if ($type === 'user_override' && $value === null) {
                // Removing a restriction may restore a stronger role: check that too.
                $inherited=$this->row('SELECT MAX(p.access_level) AS level FROM tenant_user_roles ur
                    JOIN tenant_role_permissions p ON p.tenant_id=ur.tenant_id AND p.role_id=ur.role_id
                    WHERE ur.user_id=? AND ur.tenant_id=? AND p.scope_code=?', $params);
                if ((int)($inherited['level'] ?? 0)>$ceiling) {
                    throw new DomainException('Wiederherstellung überschreitet den Verwaltungsumfang.');
                }
            }
            if ($old === $value) { $this->pdo->commit(); return false; }
            if ($value === null) {
                $this->execute("DELETE FROM $table WHERE $key=? AND tenant_id=? AND scope_code=?", $params);
            } elseif ($before) {
                $this->execute("UPDATE $table SET access_level=? WHERE $key=? AND tenant_id=? AND scope_code=?", [$value->value,...$params]);
            } else {
                $this->execute("INSERT INTO $table ($key,tenant_id,scope_code,access_level) VALUES (?,?,?,?)", [...$params,$value->value]);
            }
            $this->execute('INSERT INTO tenant_permission_audit
                (actor_id,tenant_id,scope_code,change_type,subject_id,before_level,after_level,occurred_at)
                VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP(6))', [$actorId,$tenantId,$scope,$type,$subjectId,$old?->value,$value?->value]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    private function row(string $sql, array $params): array|false
    {
        $statement=$this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    private function execute(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }
}
