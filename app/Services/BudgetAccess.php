<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Who may see and edit the budget planning (Nutzerentscheidungen 17.11.2026):
 * budget.view = all departments and the overall view (read), budget.manage = everything incl. settings
 * and reopening; manually assigned users edit and close their own departments. Superadmins and
 * active global sysadmins have full access through Auth::can(). Writes recheck account state,
 * permission and assignment inside the transaction (recheck()).
 *
 * Tenant: current workspace tenant; without workspace context the legacy owner (tenant_operation_primary).
 * The module exists only for tenants with budget_settings.is_enabled = 1 (generic switch per tenant).
 */
final class BudgetAccess
{
    private ?array $assigned = null;
    private ?array $visible = null;
    /** @var array<int,bool> */
    private static array $menu = [];

    public function __construct(private readonly PDO $pdo, public readonly int $tenant, public readonly int $actor) {}

    public static function ready(PDO $pdo): bool
    {
        foreach (['budget_settings','budget_years','budget_departments','budget_department_users','budget_plans','budget_plan_lines','budget_plan_events'] as $table) {
            if (!DatabaseSchema::cachedTableExists($pdo,$table)) return false;
        }
        return true;
    }

    /** Access object for the logged-in user in the current tenant, or null when the module is unavailable. */
    public static function current(PDO $pdo): ?self
    {
        $user=Auth::user();
        if (!$user || !self::ready($pdo)) return null;
        $tenant=self::currentTenant($pdo);
        if ($tenant<=0 || !self::enabled($pdo,$tenant)) return null;
        return new self($pdo,$tenant,(int)$user['id']);
    }

    public static function currentTenant(PDO $pdo): int
    {
        $context=\App\Tenancy\TenantRequestContext::current();
        if ($context!==null) return (int)$context['tenant'];
        if (!DatabaseSchema::cachedTableExists($pdo,'tenant_operation_primary')) return 0;
        return (int)($pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn() ?: 0);
    }

    public static function enabled(PDO $pdo,int $tenant): bool
    {
        $s=$pdo->prepare('SELECT is_enabled FROM budget_settings WHERE tenant_id=?');$s->execute([$tenant]);
        return (int)$s->fetchColumn()===1;
    }

    /** Navigation: visible for budget.view/budget.manage (incl. Superadmin/Sysadmin) and assigned users. */
    public static function menuVisible(): bool
    {
        $user=(int)($_SESSION['user_id']??0);
        if ($user<=0) return false;
        // Per request and user only (navigation renders it several times); never stored beyond the request.
        if (array_key_exists($user,self::$menu)) return self::$menu[$user];
        try {
            $pdo=\App\Core\Database::optionalPdo();
            $access=$pdo===null?null:self::current($pdo);
            return self::$menu[$user]=$access!==null && $access->canOpenModule();
        } catch (\Throwable) { return self::$menu[$user]=false; }
    }

    /** Tests: forget the per-request navigation result. */
    public static function reset(): void { self::$menu=[]; }

    /** @var array<string,bool> */
    private array $holds = [];

    public function canManage(): bool { return $this->holds('budget.manage'); }
    public function canViewAll(): bool { return $this->canManage() || $this->holds('budget.view'); }

    /**
     * Permission of the acting user: role grant or Superadmin/Sysadmin role (same rule as Auth::can()).
     * For the session user Auth::can() must agree as well, so a deliberately chosen role view stays effective.
     */
    private function holds(string $permission,bool $fresh=false): bool
    {
        if (!$fresh && isset($this->holds[$permission])) return $this->holds[$permission];
        $s=$this->pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
            WHERE ur.user_id=? AND (LOWER(r.code) IN ('superadmin','sysadmin') OR LOWER(r.name) IN ('superadmin','sysadmin')
              OR EXISTS (SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=r.id AND p.code=?)) LIMIT 1".($fresh?' LOCK IN SHARE MODE':''));
        $s->execute([$this->actor,$permission]);
        $ok=(bool)$s->fetchColumn();
        if ($ok && (int)($_SESSION['user_id']??0)===$this->actor) $ok=Auth::can($permission);
        return $this->holds[$permission]=$ok;
    }

    /** @return int[] active departments of this tenant assigned to the actor */
    public function assignedDepartments(): array
    {
        if ($this->assigned===null) {
            $s=$this->pdo->prepare('SELECT d.id FROM budget_department_users du JOIN budget_departments d ON d.id=du.department_id WHERE du.user_id=? AND d.tenant_id=? AND d.is_active=1 ORDER BY d.sort_order,d.number');
            $s->execute([$this->actor,$this->tenant]);
            $this->assigned=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
        }
        return $this->assigned;
    }

    /** Summen-Abteilungen (Migration 514) vorhanden? Ohne Migration verhalten sich alle Abteilungen wie bisher. */
    public static function sumsReady(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo,'budget_departments','kind') && DatabaseSchema::cachedHasColumn($pdo,'budget_departments','parent_id');
    }

    /**
     * Departments the actor may see without budget.view: own assignments plus the active sub-departments of assigned
     * active sum departments (Nutzerentscheidung 18.11.2026: Bearbeiter einer Summe sehen die Subs lesend).
     * @return int[]
     */
    public function visibleDepartments(): array
    {
        if ($this->visible===null) {
            $this->visible=$this->assignedDepartments();
            if ($this->visible!==[] && self::sumsReady($this->pdo)) {
                $s=$this->pdo->prepare("SELECT d.id FROM budget_departments d JOIN budget_departments p ON p.id=d.parent_id AND p.tenant_id=d.tenant_id AND p.kind='sum' AND p.is_active=1
                    WHERE d.tenant_id=? AND d.is_active=1 AND d.kind='entry' AND p.id IN (".implode(',',array_fill(0,count($this->visible),'?')).') ORDER BY d.sort_order,d.number');
                $s->execute([$this->tenant,...$this->visible]);
                $this->visible=array_values(array_unique(array_merge($this->visible,array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN)))));
            }
        }
        return $this->visible;
    }

    public function canOpenModule(): bool { return $this->canViewAll() || $this->assignedDepartments()!==[]; }
    public function canViewDepartment(int $department): bool { return $this->canViewAll() || in_array($department,$this->visibleDepartments(),true); }
    /** Assignment/permission only; whether the department takes entries at all (kind 'entry') is checked by the caller and BudgetPlanService. */
    public function canEditDepartment(int $department): bool { return $this->canManage() || in_array($department,$this->assignedDepartments(),true); }

    /**
     * Live recheck inside a write transaction: active account, permission (or assignment) and tenant switch.
     * $need: 'edit' (save/close of $department), 'manage' (reopen, settings).
     */
    public function recheck(string $need,int $department=0): void
    {
        $s=$this->pdo->prepare("SELECT status FROM users WHERE id=? LOCK IN SHARE MODE");$s->execute([$this->actor]);
        if ((string)$s->fetchColumn()!=='active') throw new DomainException('Ihr Benutzerkonto ist nicht aktiv.');
        $s=$this->pdo->prepare('SELECT is_enabled FROM budget_settings WHERE tenant_id=? LOCK IN SHARE MODE');$s->execute([$this->tenant]);
        if ((int)$s->fetchColumn()!==1) throw new DomainException('Die Budgetplanung ist für diesen Mandanten nicht freigeschaltet.');
        if ($this->holds('budget.manage',true)) return;
        if ($need==='edit' && $department>0) {
            $s=$this->pdo->prepare('SELECT 1 FROM budget_department_users du JOIN budget_departments d ON d.id=du.department_id WHERE du.user_id=? AND du.department_id=? AND d.tenant_id=? AND d.is_active=1 LOCK IN SHARE MODE');
            $s->execute([$this->actor,$department,$this->tenant]);
            if ($s->fetchColumn()) return;
        }
        throw new DomainException('Sie haben keine Berechtigung für diese Budgetänderung.');
    }
}
