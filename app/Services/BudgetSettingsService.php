<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/**
 * Budget settings per tenant (budget.manage): notification address, reminder days, planning years with
 * deadline, budget departments (number, name, management, cost centre) and their manually assigned users.
 */
final class BudgetSettingsService
{
    public function __construct(private readonly PDO $pdo) {}

    public function settings(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT * FROM budget_settings WHERE tenant_id=?');$s->execute([$tenant]);
        $row=$s->fetch(PDO::FETCH_ASSOC) ?: ['tenant_id'=>$tenant,'is_enabled'=>0,'notify_email'=>'','reminder_days'=>'','remind_after_deadline'=>0,'revision'=>0];
        $row['reminder_day_list']=self::parseDays((string)$row['reminder_days']);
        return $row;
    }

    /** "14, 7,1" → [14,7,1] (unique, descending, 1..365). */
    public static function parseDays(string $raw): array
    {
        $raw=trim($raw);
        if ($raw==='') return [];
        $days=[];
        foreach (preg_split('/[\s,;]+/',$raw) ?: [] as $part) {
            if ($part==='') continue;
            if (!preg_match('/^\d{1,3}$/D',$part) || (int)$part<1 || (int)$part>365) throw new DomainException('Bitte Tage zwischen 1 und 365 durch Komma getrennt eingeben, z. B. 14, 7, 1.');
            $days[(int)$part]=(int)$part;
        }
        if (count($days)>10) throw new DomainException('Bitte höchstens zehn Erinnerungstage angeben.');
        rsort($days);
        return array_values($days);
    }

    public function saveSettings(BudgetAccess $access,array $input,int $expectedRevision): void
    {
        $email=trim((string)($input['notify_email']??''));
        $errors=[];
        if ($email!=='' && (mb_strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL))) $errors['notify_email']='Bitte eine gültige E-Mail-Adresse eingeben.';
        try { $days=self::parseDays((string)($input['reminder_days']??'')); } catch (DomainException $e) { $errors['reminder_days']=$e->getMessage(); $days=[]; }
        if ($errors) throw new BudgetValidation($errors);
        $after=!empty($input['remind_after_deadline'])?1:0;
        $this->transaction(function() use ($access,$email,$days,$after,$expectedRevision): void {
            $access->recheck('manage');
            $s=$this->pdo->prepare('SELECT * FROM budget_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$access->tenant]);
            $before=$s->fetch(PDO::FETCH_ASSOC);
            if (!$before || (int)$before['revision']!==$expectedRevision) throw new BudgetConflict('Die Einstellungen wurden inzwischen geändert. Bitte neu laden.');
            $this->pdo->prepare('UPDATE budget_settings SET notify_email=?,reminder_days=?,remind_after_deadline=?,revision=revision+1,updated_by=?,updated_at=? WHERE tenant_id=?')
                ->execute([$email,implode(',',$days),$after,$access->actor,date('Y-m-d H:i:s'),$access->tenant]);
            Audit::log('budget.settings.saved',$access->actor,'budget_settings',(string)$access->tenant,['before'=>['notify_email'=>$before['notify_email'],'reminder_days'=>$before['reminder_days'],'remind_after_deadline'=>(int)$before['remind_after_deadline']],'after'=>['notify_email'=>$email,'reminder_days'=>implode(',',$days),'remind_after_deadline'=>$after]]);
        });
    }

    /** Creates a planning year or changes its deadline. */
    public function saveYear(BudgetAccess $access,array $input): int
    {
        $year=(int)($input['year']??0);$deadlineRaw=trim((string)($input['deadline']??''));
        $errors=[];
        if ($year<2000 || $year>2100) $errors['year']='Bitte ein Jahr zwischen 2000 und 2100 eingeben.';
        $deadline=null;
        if ($deadlineRaw!=='') {
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$deadlineRaw);
            if (!$date || $date->format('Y-m-d')!==$deadlineRaw) $errors['deadline']='Bitte ein gültiges Datum wählen.'; else $deadline=$deadlineRaw;
        }
        if ($errors) throw new BudgetValidation($errors);
        $this->transaction(function() use ($access,$year,$deadline): void {
            $access->recheck('manage');
            $now=date('Y-m-d H:i:s');
            $s=$this->pdo->prepare('SELECT deadline FROM budget_years WHERE tenant_id=? AND year=? FOR UPDATE');$s->execute([$access->tenant,$year]);
            $before=$s->fetch(PDO::FETCH_ASSOC);
            if ($before) $this->pdo->prepare('UPDATE budget_years SET deadline=?,updated_by=?,updated_at=? WHERE tenant_id=? AND year=?')->execute([$deadline,$access->actor,$now,$access->tenant,$year]);
            else $this->pdo->prepare('INSERT INTO budget_years (tenant_id,year,deadline,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?)')->execute([$access->tenant,$year,$deadline,$access->actor,$now,$access->actor,$now]);
            Audit::log($before?'budget.year.updated':'budget.year.created',$access->actor,'budget_year',$access->tenant.':'.$year,['before'=>$before?:null,'after'=>['deadline'=>$deadline]]);
        });
        return $year;
    }

    /** @return array<int,array> departments of the tenant with assigned users */
    public function departments(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT * FROM budget_departments WHERE tenant_id=? ORDER BY is_active DESC,sort_order,number,name');$s->execute([$tenant]);
        $rows=[];foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int)$r['id']]=$r+['users'=>[]];
        if ($rows) {
            $s=$this->pdo->prepare('SELECT du.department_id,u.id,u.name,u.email,u.status FROM budget_department_users du JOIN users u ON u.id=du.user_id WHERE du.department_id IN ('.implode(',',array_fill(0,count($rows),'?')).') ORDER BY u.name');
            $s->execute(array_keys($rows));
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $u) $rows[(int)$u['department_id']]['users'][]=$u;
        }
        return $rows;
    }

    /**
     * Einstellungsliste (Nutzerauftrag 25.11.2026, wie Budgetübersicht): Sub-Abteilungen folgen direkt ihrer
     * Summen-Abteilung (depth 1) in der bestehenden Reihenfolge; ohne vorhandene Summe bleiben sie oben (depth 0).
     * @param array<int,array> $departments result of departments()
     * @return array<int,array> same rows (id keys) in list order with 'depth'
     */
    public static function listOrder(array $departments): array
    {
        $children=[];
        foreach ($departments as $id=>$d) {
            $parent=($d['kind']??'entry')==='sum'?0:(int)($d['parent_id']??0);
            if ($parent>0 && ($departments[$parent]['kind']??'entry')==='sum') $children[$parent][]=$id;
        }
        $isChild=$children?array_fill_keys(array_merge(...array_values($children)),true):[];
        $list=[];
        foreach ($departments as $id=>$d) {
            if (isset($isChild[$id])) continue;
            $list[$id]=$d+['depth'=>0];
            foreach ($children[$id]??[] as $child) $list[$child]=$departments[$child]+['depth'=>1];
        }
        return $list;
    }

    /** Active users that are active members of the tenant (assignment candidates). */
    public function candidateUsers(int $tenant): array
    {
        if (DatabaseSchema::cachedTableExists($this->pdo,'user_tenant_memberships')) {
            $s=$this->pdo->prepare("SELECT u.id,u.name,u.email FROM users u JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active' WHERE u.status='active' ORDER BY u.name");
            $s->execute([$tenant]);
        } else {
            $s=$this->pdo->query("SELECT id,name,email FROM users WHERE status='active' ORDER BY name");
        }
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveDepartment(BudgetAccess $access,array $input): int
    {
        $id=(int)($input['id']??0);
        $number=trim((string)($input['number']??''));$name=trim(preg_replace('/\s+/u',' ',(string)($input['name']??''))??'');
        $manager=trim(preg_replace('/\s+/u',' ',(string)($input['manager_name']??''))??'');$costCenter=trim((string)($input['cost_center']??''));
        $sort=(int)($input['sort_order']??100);$active=!empty($input['is_active'])?1:0;
        // Summen-Abteilungen (Nutzerauftrag 18.11.2026): Art „Erfassung“ oder „Summe“, Erfassungs-Abteilungen optional einer Summe zugeordnet (eine Ebene).
        $sums=BudgetAccess::sumsReady($this->pdo);
        $kind=$sums && ($input['kind']??'entry')==='sum'?'sum':'entry';
        $parent=$sums && $kind==='entry'?max(0,(int)($input['parent_id']??0)):0;
        $users=array_values(array_unique(array_filter(array_map('intval',is_array($input['user_ids']??null)?$input['user_ids']:[]),static fn(int $v)=>$v>0)));
        $errors=[];
        if ($number==='' || mb_strlen($number)>20) $errors['number']='Bitte eine Bereichsnummer mit höchstens 20 Zeichen eingeben.';
        if ($name==='' || mb_strlen($name)>190) $errors['name']='Bitte eine Bezeichnung mit höchstens 190 Zeichen eingeben.';
        if (mb_strlen($manager)>190) $errors['manager_name']='Bitte höchstens 190 Zeichen eingeben.';
        if (($kind==='entry' && $costCenter==='') || mb_strlen($costCenter)>20) $errors['cost_center']='Bitte eine Kostenstelle mit höchstens 20 Zeichen eingeben.';
        if ($parent>0 && $parent===$id) $errors['parent_id']='Eine Abteilung kann nicht zu sich selbst gehören.';
        if (count($users)>50) $errors['user_ids']='Bitte höchstens 50 Bearbeiter zuordnen.';
        if ($errors) throw new BudgetValidation($errors);
        return $this->transaction(function() use ($access,$id,$number,$name,$manager,$costCenter,$sort,$active,$users,$input,$sums,$kind,$parent): int {
            $access->recheck('manage');
            $now=date('Y-m-d H:i:s');
            $s=$this->pdo->prepare('SELECT id FROM budget_departments WHERE tenant_id=? AND number=? AND id<>? LOCK IN SHARE MODE');$s->execute([$access->tenant,$number,$id]);
            if ($s->fetchColumn()) throw new BudgetValidation(['number'=>'Diese Bereichsnummer ist bereits vergeben.']);
            if ($users) {
                $allowed=array_map(static fn($u)=>(int)$u['id'],$this->candidateUsers($access->tenant));
                if (array_diff($users,$allowed)) throw new BudgetValidation(['user_ids'=>'Bitte nur aktive Benutzer dieses Mandanten zuordnen.']);
            }
            if ($parent>0) {
                $s=$this->pdo->prepare("SELECT 1 FROM budget_departments WHERE id=? AND tenant_id=? AND kind='sum' LOCK IN SHARE MODE");$s->execute([$parent,$access->tenant]);
                if (!$s->fetchColumn()) throw new BudgetValidation(['parent_id'=>'Bitte eine Summen-Abteilung dieses Mandanten wählen.']);
            }
            $before=null;
            if ($id>0) {
                $s=$this->pdo->prepare('SELECT * FROM budget_departments WHERE id=? AND tenant_id=? FOR UPDATE');$s->execute([$id,$access->tenant]);
                $before=$s->fetch(PDO::FETCH_ASSOC);
                if (!$before) throw new DomainException('Budget-Abteilung nicht gefunden.');
                if ((int)$before['revision']!==(int)($input['revision']??-1)) throw new BudgetConflict('Die Budget-Abteilung wurde inzwischen geändert. Bitte neu laden.');
                if ($sums && $kind==='sum' && ($before['kind']??'entry')!=='sum') {
                    $s=$this->pdo->prepare('SELECT 1 FROM budget_plans WHERE department_id=? LIMIT 1 LOCK IN SHARE MODE');$s->execute([$id]);
                    if ($s->fetchColumn()) throw new BudgetValidation(['kind'=>'Für diese Abteilung ist bereits ein Budget erfasst; sie kann keine Summen-Abteilung werden.']);
                }
                if ($sums && $kind==='entry' && ($before['kind']??'entry')==='sum') {
                    $s=$this->pdo->prepare('SELECT 1 FROM budget_departments WHERE parent_id=? LIMIT 1 LOCK IN SHARE MODE');$s->execute([$id]);
                    if ($s->fetchColumn()) throw new BudgetValidation(['kind'=>'Dieser Summen-Abteilung sind noch Sub-Abteilungen zugeordnet. Bitte zuerst die Zuordnung bei den Sub-Abteilungen entfernen.']);
                }
                if ($sums) {
                    $this->pdo->prepare('UPDATE budget_departments SET number=?,name=?,manager_name=?,cost_center=?,kind=?,parent_id=?,sort_order=?,is_active=?,revision=revision+1,updated_by=?,updated_at=? WHERE id=?')
                        ->execute([$number,$name,$manager,$costCenter,$kind,$parent>0?$parent:null,$sort,$active,$access->actor,$now,$id]);
                } else {
                    $this->pdo->prepare('UPDATE budget_departments SET number=?,name=?,manager_name=?,cost_center=?,sort_order=?,is_active=?,revision=revision+1,updated_by=?,updated_at=? WHERE id=?')
                        ->execute([$number,$name,$manager,$costCenter,$sort,$active,$access->actor,$now,$id]);
                }
                $s=$this->pdo->prepare('SELECT user_id FROM budget_department_users WHERE department_id=? ORDER BY user_id');$s->execute([$id]);
                $before['users']=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
            } else {
                if ($sums) {
                    $this->pdo->prepare('INSERT INTO budget_departments (tenant_id,number,name,manager_name,cost_center,kind,parent_id,is_active,sort_order,revision,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,?,?,?,?)')
                        ->execute([$access->tenant,$number,$name,$manager,$costCenter,$kind,$parent>0?$parent:null,$active,$sort,$access->actor,$now,$access->actor,$now]);
                } else {
                    $this->pdo->prepare('INSERT INTO budget_departments (tenant_id,number,name,manager_name,cost_center,is_active,sort_order,revision,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,1,?,?,?,?)')
                        ->execute([$access->tenant,$number,$name,$manager,$costCenter,$active,$sort,$access->actor,$now,$access->actor,$now]);
                }
                $id=(int)($this->pdo instanceof \App\Core\AuditedPDO ? $this->pdo->lastInsertIdForTable('budget_departments') : $this->pdo->lastInsertId());
            }
            $current=$before['users']??[];sort($users);
            if ($current!==$users) {
                if ($remove=array_diff($current,$users)) $this->pdo->prepare('DELETE FROM budget_department_users WHERE department_id=? AND user_id IN ('.implode(',',array_fill(0,count($remove),'?')).')')->execute([$id,...array_values($remove)]);
                foreach (array_diff($users,$current) as $user) $this->pdo->prepare('INSERT INTO budget_department_users (department_id,user_id,created_by,created_at) VALUES (?,?,?,?)')->execute([$id,$user,$access->actor,$now]);
            }
            Audit::log($before?'budget.department.updated':'budget.department.created',$access->actor,'budget_department',(string)$id,['before'=>$before,'after'=>compact('number','name','manager','costCenter','kind','parent','sort','active','users')]);
            return $id;
        });
    }

    private function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try { $result=$work(); $this->pdo->commit(); return $result; }
        catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
}
