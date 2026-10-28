<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\Database;
use App\Tenancy\TenantWorkspace;
use DomainException;
use PDO;

/** Wenzel customer templates are never delivered as anonymous public assets. */
final class FreightConverterAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public function context(int $actor, array &$session, bool $lock = false): array
    {
        $sys = SysadminAccess::USER_SQL;
        $statement = $this->pdo->prepare("SELECT t.id, $sys AS is_sysadmin
            FROM users u JOIN app_tenants t ON t.code='wenzel' AND t.access_enabled=1
            LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id
            WHERE u.id=? AND u.status='active' AND ($sys OR m.status='active') LIMIT 1".($lock && $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $statement->execute([$actor]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Der Frachtdaten-Konverter ist für den Wenzel-Mandanten freigegeben.');
        $tenant = (int)$row['id'];
        if ($lock && (bool)$row['is_sysadmin'] && !SysadminAccess::allows($this->pdo, $actor, true)) {
            throw new DomainException('Berechtigung wurde entzogen.');
        }
        if (TenantWorkspace::enabled() && !(bool)$row['is_sysadmin']) {
            (new TenantWorkspace($this->pdo))->requireCurrent($actor, $tenant, $session);
        }
        return ['tenant'=>$tenant, 'actor'=>$actor, 'sysadmin'=>(bool)$row['is_sysadmin'], 'storageScope'=>'weconnect.freight-converter.v1.'.$tenant.'.'.$actor.'.'];
    }

    public static function menu(?array $user): bool
    {
        if (!$user || (int)($user['id'] ?? 0) < 1) return false;
        try {
            (new self(Database::pdo()))->context((int)$user['id'], $_SESSION);
            return true;
        } catch (\Throwable) { return false; }
    }
}
