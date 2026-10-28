<?php
declare(strict_types=1);
namespace App\Services\Toll;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\{PermissionConflict,TenantAccess};
use DomainException;
use PDO;
use Throwable;

final class TenantTollSettings
{
    public function __construct(private readonly PDO $pdo) {}

    public static function visible(): bool
    {
        try {
            $actor = (int)(\App\Auth\Auth::user()['id'] ?? 0);
            return $actor > 0 && (new self(\App\Core\Database::pdo()))->contexts($actor,\App\Auth\Auth::viewAsRoleId()) !== [];
        } catch (Throwable) { return false; }
    }

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'tenant_toll_settings')
            && DatabaseSchema::tableExists($this->pdo,'tenant_toll_settings_audit');
    }

    /** Same global settings permissions as the existing tenant standard-values form. */
    public function permission(int $actor, string $permission, ?int $viewRole = null, bool $lock = false): bool
    {
        if (!in_array($permission,['settings.view','settings.edit'],true)) throw new \LogicException('Ungültige Einstellungsberechtigung.');
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $this->pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);
        $q->execute([$actor]);
        if ($q->fetchColumn() !== 'active') throw new DomainException('Aktives Benutzerkonto erforderlich.');
        $sysadmin = $viewRole === null && SysadminAccess::allows($this->pdo,$actor,$lock);
        if ($sysadmin) return true;
        if ($viewRole !== null) {
            $q = $this->pdo->prepare('SELECT rp.role_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code=?'.$suffix);
            $q->execute([$viewRole,$permission]);
        } else {
            $q = $this->pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (p.code=? OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
            $q->execute([$actor,$permission]);
        }
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung für diese Maut-Einstellung.');
        return false;
    }

    public function contexts(int $actor, ?int $viewRole = null): array
    {
        if ($this->permission($actor,'settings.view',$viewRole)) {
            return $this->pdo->query('SELECT id,code,name FROM app_tenants ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
        }
        $q = $this->pdo->prepare('SELECT t.id,t.code,t.name FROM app_tenants t JOIN user_tenant_memberships m ON m.tenant_id=t.id JOIN users u ON u.id=m.user_id WHERE u.id=? AND '.TenantAccess::ACTIVE_MEMBERSHIP_SQL.' ORDER BY t.name,t.id');
        $q->execute([$actor]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function authorize(int $actor, int $tenant, string $permission = 'settings.view', ?int $viewRole = null, bool $lock = false): void
    {
        $sysadmin = $this->permission($actor,$permission,$viewRole,$lock);
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $this->pdo->prepare('SELECT access_enabled FROM app_tenants WHERE id=?'.$suffix);
        $q->execute([$tenant]); $enabled = $q->fetchColumn();
        if ($tenant <= 0 || $enabled === false) throw new DomainException('Mandant nicht gefunden.');
        if ($sysadmin) return;
        $q = $this->pdo->prepare('SELECT status FROM user_tenant_memberships WHERE user_id=? AND tenant_id=?'.$suffix);
        $q->execute([$actor,$tenant]);
        if ((int)$enabled !== 1 || $q->fetchColumn() !== 'active') throw new DomainException('Kein Zugriff auf diesen Mandanten.');
    }

    /** Internal read for an already authorized explicit tenant; never infers a session/default tenant. */
    public function load(int $tenant): array
    {
        if ($tenant <= 0) throw new DomainException('Mandant erforderlich.');
        $q = $this->pdo->prepare('SELECT t.id,s.nl_correction_cents,s.revision FROM app_tenants t LEFT JOIN tenant_toll_settings s ON s.tenant_id=t.id WHERE t.id=?');
        $q->execute([$tenant]); $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mandant nicht gefunden.');
        return ['tenant_id'=>$tenant,'nl_correction_cents'=>(int)($row['nl_correction_cents'] ?? 1250),'revision'=>(int)($row['revision'] ?? 0)];
    }

    public function save(int $actor, int $tenant, int $revision, mixed $amount): void
    {
        $cents = InternalCorrection::parseEuro($amount);
        $this->pdo->beginTransaction();
        try {
            // Lock live account, role/permission, tenant and membership before checking the revision.
            $this->authorize($actor,$tenant,'settings.edit',null,true);
            $this->authorize($actor,$tenant,'settings.view',null,true);
            $before = $this->load($tenant);
            if ($revision !== $before['revision']) throw new PermissionConflict('Die Maut-Einstellung wurde inzwischen geändert. Bitte neu laden und die Werte abgleichen.');
            $q = $this->pdo->prepare('INSERT INTO tenant_toll_settings(tenant_id,nl_correction_cents,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE nl_correction_cents=VALUES(nl_correction_cents),revision=revision+1,updated_at=CURRENT_TIMESTAMP(6)');
            $q->execute([$tenant,$cents]);
            $after = ['tenant_id'=>$tenant,'nl_correction_cents'=>$cents,'revision'=>$revision+1];
            $this->pdo->prepare('INSERT INTO tenant_toll_settings_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')
                ->execute([$tenant,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
