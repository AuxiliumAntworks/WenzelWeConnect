<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/**
 * Recipients of the dynamic newsletter list "Budget-Bearbeiter" (Nutzerentscheidungen 18.11.2026):
 * - active users assigned to an active budget department of the tenant (same rule as the budget notifications),
 * - active users whose role explicitly grants budget.manage and who hold an active membership in the tenant
 *   (Superadmin/Sysadmin only if their role carries the explicit grant – no implicit full access here),
 * - the budget notification address of the tenant (once, as its own recipient).
 * Every address appears once. Each recipient carries the variable {budget_link} (budget overview, no year).
 */
final class BudgetNewsletterRecipients
{
    public const LIST_NAME='Budget-Bearbeiter';
    public const LINK_KEY='budget_link';
    public const LINK_LABEL='Link zur Budgetplanung';
    public const OVERVIEW_PATH='/system/controlling/budget';

    public function __construct(private readonly PDO $pdo) {}

    /** True when the budget planning is installed and switched on for the tenant. */
    public function available(int $tenant): bool
    {
        return $tenant>0 && BudgetAccess::ready($this->pdo) && BudgetAccess::enabled($this->pdo,$tenant);
    }

    /** Absolute link to the budget overview; host of the tenant entry domain, else the given fallback base. */
    public function link(int $tenant,string $fallbackBase=''): string
    {
        $base=(new BudgetNotificationService($this->pdo))->base($tenant);
        if ($base==='') $base=rtrim($fallbackBase,'/');
        return $base===''?'':$base.self::OVERVIEW_PATH;
    }

    /**
     * @return list<array{email:string,first_name:string,last_name:string,company_name:string,department:string,source:string,custom_fields:array<string,string>}>
     */
    public function recipients(int $tenant,string $link): array
    {
        if (!$this->available($tenant)) return [];
        $rows=[];
        // Assigned editors of active departments (several departments → names joined, one recipient).
        $s=$this->pdo->prepare("SELECT u.id,u.email,u.name,u.first_name,u.last_name,d.number,d.name department_name
            FROM budget_department_users du
            JOIN budget_departments d ON d.id=du.department_id AND d.tenant_id=? AND d.is_active=1
            JOIN users u ON u.id=du.user_id AND u.status='active'
            ORDER BY d.sort_order,d.number,u.id");
        $s->execute([$tenant]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $key=(int)$r['id'];
            $rows[$key]??=['user'=>$r,'departments'=>[]];
            $rows[$key]['departments'][]=trim((string)$r['number'].' '.(string)$r['department_name']);
        }
        // Explicit role grant budget.manage plus active membership in the tenant.
        $s=$this->pdo->prepare("SELECT DISTINCT u.id,u.email,u.name,u.first_name,u.last_name
            FROM users u
            JOIN user_roles ur ON ur.user_id=u.id
            JOIN role_permissions rp ON rp.role_id=ur.role_id
            JOIN permissions p ON p.id=rp.permission_id AND p.code='budget.manage'
            JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active'
            JOIN app_tenants t ON t.id=m.tenant_id AND t.access_enabled=1
            WHERE u.status='active'
            ORDER BY u.id");
        $s->execute([$tenant]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[(int)$r['id']]??=['user'=>$r,'departments'=>[]];
        }
        $out=[];
        foreach ($rows as $row) {
            $u=$row['user'];
            $email=self::email($u['email']??'');
            if ($email==='' || isset($out[$email])) continue;
            [$first,$last]=self::names($u);
            $out[$email]=['email'=>$email,'first_name'=>$first,'last_name'=>$last,'company_name'=>'','department'=>mb_substr(implode(', ',$row['departments']),0,150),'source'=>'budget_user','custom_fields'=>[self::LINK_KEY=>$link]];
        }
        $notify=self::email($this->notifyAddress($tenant));
        if ($notify!=='' && !isset($out[$notify])) {
            $out[$notify]=['email'=>$notify,'first_name'=>'','last_name'=>'','company_name'=>'','department'=>'','source'=>'budget_user','custom_fields'=>[self::LINK_KEY=>$link]];
        }
        return array_values($out);
    }

    private function notifyAddress(int $tenant): string
    {
        $s=$this->pdo->prepare('SELECT notify_email FROM budget_settings WHERE tenant_id=?');
        $s->execute([$tenant]);
        return (string)($s->fetchColumn() ?: '');
    }

    private static function email(mixed $value): string
    {
        $email=strtolower(trim((string)$value));
        return filter_var($email,FILTER_VALIDATE_EMAIL)?mb_substr($email,0,320):'';
    }

    /** @return array{0:string,1:string} */
    private static function names(array $u): array
    {
        $first=trim((string)($u['first_name']??''));$last=trim((string)($u['last_name']??''));
        if ($first==='' && $last==='') {
            $name=trim((string)($u['name']??''));
            $pos=mb_strrpos($name,' ');
            if ($pos===false) { $first=$name; } else { $first=trim(mb_substr($name,0,$pos)); $last=trim(mb_substr($name,$pos+1)); }
        }
        return [mb_substr($first,0,120),mb_substr($last,0,120)];
    }
}
