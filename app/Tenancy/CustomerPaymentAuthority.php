<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use PDO;
use RuntimeException;

final class CustomerPaymentAuthority
{
    public function __construct(private readonly PDO $pdo) {}

    public function contexts(int $actor, bool $edit = false, bool $lock = false): array
    {
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        if ($lock) {
            $q = $this->pdo->prepare('SELECT u.id FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id WHERE u.id=? FOR UPDATE');
            $q->execute([$actor]); $q->fetchAll();
        }
        $q = $this->pdo->prepare("SELECT t.id,t.code,t.name FROM users u JOIN app_tenants t ON 1=1 WHERE u.id=? AND u.status='active' AND (".SysadminAccess::USER_SQL." OR (t.access_enabled=1 AND EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=t.id AND m.status='active') AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin' OR p.code=?)))) ORDER BY t.id".($lock?' FOR UPDATE':''));
        $q->execute([$actor, $edit?'customers.edit':'customers.view']);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function require(int $actor, int $tenant, bool $edit=false, bool $lock=false): void
    {
        foreach ($this->contexts($actor,$edit,$lock) as $row) if ((int)$row['id']===$tenant) return;
        throw new RuntimeException('Keine Berechtigung für die Zahlungsbedingungen dieses Mandanten.',403);
    }
}
