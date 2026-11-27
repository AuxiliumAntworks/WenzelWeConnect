<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use DomainException;
use PDO;
use Throwable;

/** Reading, saving, closing and reopening budget plans (one plan per department and year). */
final class BudgetPlanService
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<int,array> years of the tenant, newest first */
    public function years(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT year,deadline FROM budget_years WHERE tenant_id=? ORDER BY year DESC');$s->execute([$tenant]);
        $rows=[];foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int)$r['year']]=['year'=>(int)$r['year'],'deadline'=>$r['deadline']];
        return $rows;
    }

    public function department(int $tenant,int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT * FROM budget_departments WHERE id=? AND tenant_id=?');$s->execute([$id,$tenant]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Active departments (optionally restricted) with plan state and totals for the year (no previous-year comparison, Nutzerentscheidung 18.11.2026).
     * Summen-Abteilungen (Nutzerauftrag 18.11.2026): display order = sort position; the displayed sub-departments of a
     * sum follow directly below it (depth 1). A sum has no plan; its totals are the sum of its displayed active subs,
     * with counters for the status („x von y final abgeschlossen“). The overall totals contain entry departments only,
     * so sub-departments count once. Subs of a sum that is not displayed (inactive or not visible) stay top level.
     * @return array{departments:array<int,array>,totals:array,sums:array<int,array>}
     */
    public function overview(int $tenant,int $year,?array $onlyDepartments=null): array
    {
        $empty=['departments'=>[],'totals'=>BudgetPlanCalculator::sum([]),'sums'=>[]];
        if ($onlyDepartments===[]) return $empty;
        $sums=BudgetAccess::sumsReady($this->pdo);
        $sql='SELECT d.id,d.number,d.name,d.manager_name,d.cost_center'.($sums?',d.kind,d.parent_id':'').' FROM budget_departments d WHERE d.tenant_id=? AND d.is_active=1';
        $params=[$tenant];
        if ($onlyDepartments!==null) { $sql.=' AND d.id IN ('.implode(',',array_fill(0,count($onlyDepartments),'?')).')'; array_push($params,...$onlyDepartments); }
        $s=$this->pdo->prepare($sql.' ORDER BY d.sort_order,d.number,d.name');$s->execute($params);
        $loaded=[];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $d['kind']=($d['kind']??'entry')==='sum'?'sum':'entry';
            $d['parent_id']=$d['kind']==='entry'?(int)($d['parent_id']??0):0;
            $loaded[(int)$d['id']]=$d+['plan'=>null,'totals'=>null,'depth'=>0,'children'=>[],'sub_total'=>0,'sub_closed'=>0];
        }
        if (!$loaded) return $empty;
        $entries=array_keys(array_filter($loaded,static fn(array $d): bool=>$d['kind']==='entry'));
        $plans=$this->plansWithLines($tenant,$entries,[$year]);
        $current=[];
        foreach ($entries as $id) {
            if (isset($plans[$id][$year])) { $loaded[$id]['plan']=$plans[$id][$year]['plan']; $loaded[$id]['totals']=BudgetPlanCalculator::totals($plans[$id][$year]['lines']); $current[]=$loaded[$id]['totals']; }
        }
        // Zuordnung nur zu angezeigten Summen; sonst bleibt die Sub-Abteilung oben.
        foreach ($entries as $id) {
            $parent=$loaded[$id]['parent_id'];
            if ($parent>0 && isset($loaded[$parent]) && $loaded[$parent]['kind']==='sum') { $loaded[$parent]['children'][]=$id; $loaded[$id]['depth']=1; }
        }
        $departments=[];$sumRows=[];
        foreach ($loaded as $id=>$d) {
            if ($d['depth']===1) continue;
            if ($d['kind']==='sum') {
                $childTotals=[];
                foreach ($d['children'] as $child) {
                    $d['sub_total']++;
                    if (($loaded[$child]['plan']['status']??'')==='closed') $d['sub_closed']++;
                    if ($loaded[$child]['totals']!==null) $childTotals[]=$loaded[$child]['totals'];
                }
                $d['totals']=$childTotals?BudgetPlanCalculator::sum($childTotals):null;
                $departments[$id]=$d;$sumRows[$id]=$d;
                foreach ($d['children'] as $child) $departments[$child]=$loaded[$child];
            } else {
                $departments[$id]=$d;
            }
        }
        return ['departments'=>$departments,'totals'=>BudgetPlanCalculator::sum($current),'sums'=>$sumRows];
    }

    /**
     * Read-only data of a sum department (Nutzerauftrag 18.11.2026): its active sub-departments with plan and totals
     * and the summed totals. Sub-departments without a plan count with 0.
     * @return array{children:array<int,array>,totals:array,closed:int}
     */
    public function loadSum(int $tenant,int $sum,int $year): array
    {
        $s=$this->pdo->prepare("SELECT d.id,d.number,d.name,d.manager_name,d.cost_center FROM budget_departments d WHERE d.tenant_id=? AND d.parent_id=? AND d.kind='entry' AND d.is_active=1 ORDER BY d.sort_order,d.number,d.name");
        $s->execute([$tenant,$sum]);
        $children=[];foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $d) $children[(int)$d['id']]=$d+['plan'=>null,'totals'=>null];
        $plans=$this->plansWithLines($tenant,array_keys($children),[$year]);
        $list=[];$closed=0;
        foreach ($children as $id=>&$d) {
            $d['totals']=BudgetPlanCalculator::totals($plans[$id][$year]['lines']??BudgetPlanCalculator::emptyLines());
            if (isset($plans[$id][$year])) { $d['plan']=$plans[$id][$year]['plan']; if ($d['plan']['status']==='closed') $closed++; }
            $list[]=$d['totals'];
        }
        unset($d);
        return ['children'=>$children,'totals'=>BudgetPlanCalculator::sum($list),'closed'=>$closed];
    }

    /** Plan (or null), lines and area notes of one department/year. */
    public function load(int $tenant,int $department,int $year): array
    {
        $plans=$this->plansWithLines($tenant,[$department],[$year]);
        $current=$plans[$department][$year]??['plan'=>null,'lines'=>BudgetPlanCalculator::emptyLines()];
        $notes=$current['plan']?$this->notesForPlan((int)$current['plan']['id']):BudgetPlanCalculator::emptyNotes();
        return $current+['notes'=>$notes];
    }

    /**
     * Saves the lines and area notes; with $close the plan is closed afterwards when complete.
     * @param array<string,string> $notes area → Editor.js JSON ('' = no note)
     * @param ?string $importFile Dateiname, wenn die Werte aus einer Excel-Vorschau übernommen werden (nur Protokoll, Nutzerauftrag 23.11.2026)
     * @return array{plan_id:int,changed:bool,closed:bool,missing:array<string,string>}
     */
    public function save(BudgetAccess $access,int $department,int $year,array $lines,array $notes,int $expectedRevision,bool $close,?string $importFile=null): array
    {
        $tenant=$access->tenant;$actor=$access->actor;
        $this->pdo->beginTransaction();
        try {
            $access->recheck('edit',$department);
            $this->requireYear($tenant,$year,true);
            $dept=$this->lockedDepartment($tenant,$department);
            $plan=$this->lockedPlan($tenant,$department,$year);
            $now=date('Y-m-d H:i:s');
            if ($plan===null) {
                if ($expectedRevision!==0) throw new BudgetConflict('Das Budget wurde inzwischen von jemand anderem angelegt. Bitte neu laden.');
                try {
                    $this->pdo->prepare('INSERT INTO budget_plans (tenant_id,department_id,year,status,revision,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([$tenant,$department,$year,'open',0,$actor,$now,$actor,$now]);
                } catch (\PDOException $e) {
                    if ((string)$e->getCode()==='23000') throw new BudgetConflict('Das Budget wurde inzwischen von jemand anderem angelegt. Bitte neu laden.');
                    throw $e;
                }
                $plan=$this->lockedPlan($tenant,$department,$year);
                if ($plan===null) throw new DomainException('Das Budget konnte nicht angelegt werden.');
                $existing=BudgetPlanCalculator::emptyLines();
                $existingNotes=BudgetPlanCalculator::emptyNotes();
            } else {
                if ($plan['status']==='closed') throw new DomainException('Das Budget dieser Abteilung ist final abgeschlossen und kann nicht mehr geändert werden.');
                if ((int)$plan['revision']!==$expectedRevision) throw new BudgetConflict('Das Budget wurde inzwischen von jemand anderem geändert. Bitte neu laden; Ihre Eingaben sind unten noch sichtbar.');
                $existing=$this->linesForPlans([(int)$plan['id']])[(int)$plan['id']]??BudgetPlanCalculator::emptyLines();
                $existingNotes=$this->notesForPlan((int)$plan['id']);
            }
            $planId=(int)$plan['id'];
            $notes=array_intersect_key($notes+BudgetPlanCalculator::emptyNotes(),BudgetPlanCalculator::emptyNotes());
            $linesChanged=BudgetPlanCalculator::fingerprint($existing)!==BudgetPlanCalculator::fingerprint($lines);
            $changedNotes=array_keys(array_filter($notes,static fn(string $note,string $area): bool=>$note!==($existingNotes[$area]??''),ARRAY_FILTER_USE_BOTH));
            $changed=$linesChanged || $changedNotes!==[];
            if ($changed || (int)$plan['revision']===0) {
                if ($linesChanged || (int)$plan['revision']===0) {
                    $this->pdo->prepare('DELETE FROM budget_plan_lines WHERE plan_id=?')->execute([$planId]);
                    $this->insertLines($planId,$lines);
                }
                if ($changedNotes) $this->replaceNotes($planId,$notes);
                $this->pdo->prepare('UPDATE budget_plans SET revision=revision+1,updated_by=?,updated_at=? WHERE id=?')->execute([$actor,$now,$planId]);
                if ($changed) Audit::log('budget.plan.saved',$actor,'budget_plan',(string)$planId,['tenant'=>$tenant,'department'=>$dept['number'],'year'=>$year,'before'=>BudgetPlanCalculator::totals($existing)['db1']['year'],'after'=>BudgetPlanCalculator::totals($lines)['db1']['year'],'notes_changed'=>$changedNotes]+($importFile!==null?['import_file'=>$importFile]:[]));
            }
            $missing=$close?BudgetPlanCalculator::missingForClose($lines):[];
            $closed=false;
            if ($close && !$missing) {
                $this->pdo->prepare("UPDATE budget_plans SET status='closed',closed_at=?,closed_by=?,revision=revision+1,updated_by=?,updated_at=? WHERE id=?")->execute([$now,$actor,$actor,$now,$planId]);
                $this->pdo->prepare('INSERT INTO budget_plan_events (tenant_id,plan_id,action,actor_id,reason,occurred_at) VALUES (?,?,?,?,?,?)')->execute([$tenant,$planId,'closed',$actor,'',$now]);
                Audit::log('budget.plan.closed',$actor,'budget_plan',(string)$planId,['tenant'=>$tenant,'department'=>$dept['number'],'year'=>$year]);
                $closed=true;
            }
            $this->pdo->commit();
            return ['plan_id'=>$planId,'changed'=>$changed,'closed'=>$closed,'missing'=>$missing];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Reopens a closed plan (budget.manage only), with optional reason in the event log. */
    public function reopen(BudgetAccess $access,int $department,int $year,int $expectedRevision,string $reason): int
    {
        $reason=trim(preg_replace('/\s+/u',' ',$reason)??'');
        if (mb_strlen($reason)>255) throw new DomainException('Bitte eine Begründung mit höchstens 255 Zeichen angeben.');
        $this->pdo->beginTransaction();
        try {
            $access->recheck('manage');
            $dept=$this->lockedDepartment($access->tenant,$department,false);
            $plan=$this->lockedPlan($access->tenant,$department,$year);
            if ($plan===null || $plan['status']!=='closed') throw new BudgetConflict('Das Budget ist nicht (mehr) abgeschlossen. Bitte neu laden.');
            if ((int)$plan['revision']!==$expectedRevision) throw new BudgetConflict('Das Budget wurde inzwischen geändert. Bitte neu laden.');
            $now=date('Y-m-d H:i:s');
            $this->pdo->prepare("UPDATE budget_plans SET status='open',reopened_at=?,reopened_by=?,revision=revision+1,updated_by=?,updated_at=? WHERE id=?")->execute([$now,$access->actor,$access->actor,$now,(int)$plan['id']]);
            $this->pdo->prepare('INSERT INTO budget_plan_events (tenant_id,plan_id,action,actor_id,reason,occurred_at) VALUES (?,?,?,?,?,?)')->execute([$access->tenant,(int)$plan['id'],'reopened',$access->actor,$reason,$now]);
            Audit::log('budget.plan.reopened',$access->actor,'budget_plan',(string)$plan['id'],['tenant'=>$access->tenant,'department'=>$dept['number'],'year'=>$year,'reason'=>$reason]);
            $this->pdo->commit();
            return (int)$plan['id'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Close/reopen history of one plan, newest first. */
    public function events(int $planId): array
    {
        $s=$this->pdo->prepare('SELECT e.action,e.reason,e.mail_status,e.occurred_at,u.name actor_name FROM budget_plan_events e LEFT JOIN users u ON u.id=e.actor_id WHERE e.plan_id=? ORDER BY e.id DESC LIMIT 20');
        $s->execute([$planId]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function markLastEventMail(int $planId,string $action,string $status): void
    {
        $s=$this->pdo->prepare('SELECT MAX(id) FROM budget_plan_events WHERE plan_id=? AND action=?');$s->execute([$planId,$action]);
        $id=(int)$s->fetchColumn();
        if ($id>0) $this->pdo->prepare('UPDATE budget_plan_events SET mail_status=? WHERE id=?')->execute([$status,$id]);
    }

    /** @return array<int,array<int,array{plan:array,lines:array}>> department → year → plan */
    private function plansWithLines(int $tenant,array $departments,array $years): array
    {
        if (!$departments) return [];
        $s=$this->pdo->prepare('SELECT * FROM budget_plans WHERE tenant_id=? AND department_id IN ('.implode(',',array_fill(0,count($departments),'?')).') AND year IN ('.implode(',',array_fill(0,count($years),'?')).')');
        $s->execute([$tenant,...$departments,...$years]);
        $plans=$s->fetchAll(PDO::FETCH_ASSOC);
        $lines=$this->linesForPlans(array_map(static fn($p)=>(int)$p['id'],$plans));
        $result=[];
        foreach ($plans as $plan) $result[(int)$plan['department_id']][(int)$plan['year']]=['plan'=>$plan,'lines'=>$lines[(int)$plan['id']]??BudgetPlanCalculator::emptyLines()];
        return $result;
    }

    /** @return array<int,array> plan id → lines */
    private function linesForPlans(array $planIds): array
    {
        if (!$planIds) return [];
        $s=$this->pdo->prepare('SELECT * FROM budget_plan_lines WHERE plan_id IN ('.implode(',',array_fill(0,count($planIds),'?')).')');
        $s->execute($planIds);
        $result=[];
        foreach ($planIds as $id) $result[$id]=BudgetPlanCalculator::emptyLines();
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key=$row['position_code'].':'.(int)$row['slot'];
            if (!isset($result[(int)$row['plan_id']][$key])) continue;
            $months=[];for ($m=1;$m<=12;$m++) { $v=$row[sprintf('m%02d',$m)]; $months[$m]=$v===null?null:(float)$v; }
            $result[(int)$row['plan_id']][$key]=['label'=>(string)$row['customer_label'],'months'=>$months];
        }
        return $result;
    }

    private function insertLines(int $planId,array $lines): void
    {
        $rows=[];$params=[];
        foreach ($lines as $key=>$line) {
            $hasValue=($line['label']??'')!=='' || array_filter($line['months'],static fn($v)=>$v!==null)!==[];
            if (!$hasValue) continue;
            [$code,$slot]=explode(':',$key);
            $rows[]='('.implode(',',array_fill(0,17,'?')).')';
            array_push($params,$planId,$code,(int)$slot,(string)($line['label']??''));
            for ($m=1;$m<=12;$m++) $params[]=$line['months'][$m]===null?null:number_format((float)$line['months'][$m],2,'.','');
            $params[]='';
        }
        if (!$rows) return;
        $this->pdo->prepare('INSERT INTO budget_plan_lines (plan_id,position_code,slot,customer_label,m01,m02,m03,m04,m05,m06,m07,m08,m09,m10,m11,m12,note) VALUES '.implode(',',$rows))->execute($params);
    }

    /** @return array<string,string> area → note of one plan */
    private function notesForPlan(int $planId): array
    {
        $notes=BudgetPlanCalculator::emptyNotes();
        $s=$this->pdo->prepare('SELECT area,body FROM budget_plan_notes WHERE plan_id=?');$s->execute([$planId]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) if (array_key_exists((string)$row['area'],$notes)) $notes[(string)$row['area']]=(string)$row['body'];
        return $notes;
    }

    /** @param array<string,string> $notes */
    private function replaceNotes(int $planId,array $notes): void
    {
        $this->pdo->prepare('DELETE FROM budget_plan_notes WHERE plan_id=?')->execute([$planId]);
        $rows=[];$params=[];
        foreach ($notes as $area=>$note) {
            if ($note==='') continue;
            $rows[]='(?,?,?)';array_push($params,$planId,$area,$note);
        }
        if ($rows) $this->pdo->prepare('INSERT INTO budget_plan_notes (plan_id,area,body) VALUES '.implode(',',$rows))->execute($params);
    }

    private function requireYear(int $tenant,int $year,bool $lock): void
    {
        $s=$this->pdo->prepare('SELECT 1 FROM budget_years WHERE tenant_id=? AND year=?'.($lock?' LOCK IN SHARE MODE':''));$s->execute([$tenant,$year]);
        if (!$s->fetchColumn()) throw new DomainException('Das Planungsjahr '.$year.' ist nicht angelegt.');
    }

    private function lockedDepartment(int $tenant,int $department,bool $requireActive=true): array
    {
        $s=$this->pdo->prepare('SELECT * FROM budget_departments WHERE id=? AND tenant_id=? LOCK IN SHARE MODE');$s->execute([$department,$tenant]);
        $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($requireActive && (int)$row['is_active']!==1)) throw new DomainException('Die Budget-Abteilung ist nicht (mehr) aktiv.');
        // Summen-Abteilungen haben keine eigene Erfassung (Nutzerauftrag 18.11.2026).
        if (($row['kind']??'entry')==='sum') throw new DomainException('Für eine Summen-Abteilung wird kein Budget erfasst; sie summiert ihre Sub-Abteilungen.');
        return $row;
    }

    private function lockedPlan(int $tenant,int $department,int $year): ?array
    {
        $s=$this->pdo->prepare('SELECT * FROM budget_plans WHERE tenant_id=? AND department_id=? AND year=? FOR UPDATE');$s->execute([$tenant,$department,$year]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
