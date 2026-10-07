<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Existing contact permission plus tenant membership; global Sysadmin bypasses grants. */
final class TenantContactAuthority
{
    private const PERMISSION_SQL="EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin' OR p.code='offers.blocks'))";
    public function __construct(private readonly PDO $pdo) {}

    public function contexts(int $actor,bool $lock=false): array
    {
        $s=$this->pdo->prepare("SELECT t.id,t.code,t.name FROM users u JOIN app_tenants t ON 1=1 WHERE u.id=? AND u.status='active' AND (".SysadminAccess::USER_SQL." OR (t.access_enabled=1 AND ".self::PERMISSION_SQL." AND EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=t.id AND m.status='active'))) ORDER BY t.id".($lock?' FOR UPDATE':''));
        $s->execute([$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function require(int $actor,int $tenant,bool $lock=false): void
    {
        if ($lock&&!$this->pdo->inTransaction()) throw new \LogicException('Contact writes require a transaction.');
        // Lock live role rows as well as account/membership state against revocation.
        if ($lock) {
            $s=$this->pdo->prepare('SELECT u.id FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id WHERE u.id=? FOR UPDATE');$s->execute([$actor]);$s->fetchAll();
        }
        foreach ($this->contexts($actor,$lock) as $row) if ((int)$row['id']===$tenant) return;
        throw new DomainException('Keine Berechtigung für die Ansprechpartner dieses Mandanten.');
    }
}
