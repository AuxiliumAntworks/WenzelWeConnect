<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;

/** Live global Sysadmin authority; no session-role cache or permanent grants. */
final class TenantAdministrationAuthority
{
    public function __construct(private readonly PDO $pdo) {}

    public function isSysadmin(int $actor, bool $lock=false): bool
    {
        $s=$this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status='active'
            AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')".($lock?' FOR UPDATE':''));
        $s->execute([$actor]);
        return (bool)$s->fetchColumn();
    }

    /** Called inside the writer's transaction; returns the administrative ceiling. */
    public function requireScope(int $actor,int $tenant,string $scope,int $minimum=0): int
    {
        $s=$this->pdo->prepare('SELECT access_enabled FROM app_tenants WHERE id=? FOR UPDATE');
        $s->execute([$tenant]);$enabled=$s->fetchColumn();
        if($enabled===false)throw new DomainException('Mandant nicht gefunden.');
        if($this->isSysadmin($actor,true)) {
            // Allow setup before operative release, without enabling data access.
            $s=$this->pdo->prepare('SELECT scope_code FROM tenant_permission_scopes WHERE tenant_id=? AND scope_code=?');
            $s->execute([$tenant,$scope]);
            if(!$s->fetchColumn()) {
                if($scope!=='offers')throw new DomainException('Unbekannter Verwaltungsbereich.');
                $this->pdo->prepare('INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)')->execute([$tenant,$scope]);
            }
            return 3;
        }
        $s=$this->pdo->prepare("SELECT a.max_access_level FROM tenant_permission_administrators a
            JOIN users u ON u.id=a.user_id AND u.status='active'
            JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active'
            JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1
            WHERE a.user_id=? AND a.tenant_id=? AND a.scope_code=? FOR UPDATE");
        $s->execute([$actor,$tenant,$scope]);$level=$s->fetchColumn();
        if(!(int)$enabled||$level===false||(int)$level<$minimum)throw new DomainException('Keine Verwaltungsberechtigung für diesen Bereich.');
        return (int)$level;
    }
}
