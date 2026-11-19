<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Daily reminders for budget departments that have not closed their budget yet (Nutzerentscheidung 17.11.2026):
 * X days before the deadline of the planning year (budget_settings.reminder_days) and, if enabled, daily after
 * the deadline. Recipients: assigned active users, copy to the notification address; without assigned users
 * the notification address alone. Each department/year/cycle is sent at most once (budget_reminder_deliveries).
 */
final class BudgetReminderWorker
{
    public function __construct(private readonly PDO $pdo, private readonly BudgetNotificationService $mail) {}

    /** @return array{preview:bool,items:array,sent:int,failed:int,skipped:int} */
    public function run(DateTimeImmutable $today,bool $preview=true,?int $tenant=null): array
    {
        $today=$today->setTime(0,0);
        $result=['preview'=>$preview,'date'=>$today->format('Y-m-d'),'items'=>[],'sent'=>0,'failed'=>0,'skipped'=>0];
        $sql='SELECT * FROM budget_settings WHERE is_enabled=1'.($tenant!==null?' AND tenant_id=?':'');
        $s=$this->pdo->prepare($sql);$s->execute($tenant!==null?[$tenant]:[]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $settings) {
            foreach ($this->due((int)$settings['tenant_id'],$settings,$today) as $item) {
                $result['items'][]=array_diff_key($item,['body'=>true]);
                if ($preview) continue;
                $status=$this->deliver($item);
                $result[$status]++;
            }
        }
        return $result;
    }

    private function due(int $tenant,array $settings,DateTimeImmutable $today): array
    {
        $days=BudgetSettingsService::parseDays((string)$settings['reminder_days']);
        $after=(int)$settings['remind_after_deadline']===1;
        if (!$days && !$after) return [];
        $s=$this->pdo->prepare('SELECT year,deadline FROM budget_years WHERE tenant_id=? AND deadline IS NOT NULL ORDER BY year');$s->execute([$tenant]);
        $items=[];$base=null;$notify=trim((string)$settings['notify_email']);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $y) {
            $deadline=new DateTimeImmutable((string)$y['deadline']);
            $left=(int)$today->diff($deadline)->format('%r%a');
            if ($left>0 && in_array($left,$days,true)) $cycle='before-'.$left;
            elseif ($left<0 && $after) $cycle='after-'.$today->format('Y-m-d');
            else continue;
            $year=(int)$y['year'];
            // Summen-Abteilungen haben keine eigene Erfassung und erhalten keine Erinnerung (Nutzerauftrag 18.11.2026).
            $d=$this->pdo->prepare("SELECT d.id,d.number,d.name FROM budget_departments d LEFT JOIN budget_plans p ON p.department_id=d.id AND p.year=? WHERE d.tenant_id=? AND d.is_active=1".(BudgetAccess::sumsReady($this->pdo)?" AND d.kind='entry'":'')." AND (p.id IS NULL OR p.status<>'closed') ORDER BY d.sort_order,d.number");
            $d->execute([$year,$tenant]);
            foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $dept) {
                $base??=$this->mail->base($tenant);
                $to=$this->mail->assignedEmails((int)$dept['id']);
                $cc=$notify!==''?$notify:'';
                if (!$to) { if ($cc==='') continue; $to=[$cc]; $cc=''; }
                $name=$dept['number'].' – '.$dept['name'];
                $when=$left>0?'in '.$left.' '.($left===1?'Tag':'Tagen').' ('.$deadline->format('d.m.Y').')':'seit '.$deadline->format('d.m.Y').' überschritten';
                $subject=($left>0?'Erinnerung':'Abgabetermin überschritten').': Budget '.$year.' '.$name;
                $body="Das Budget ".$year." der Budget-Abteilung ".$name." ist noch nicht final abgeschlossen.\n\nAbgabetermin: ".$when."\n\nBitte die Planwerte erfassen und das Budget final abschließen:\n".$base.BudgetNotificationService::url((int)$dept['id'],$year)."\n";
                $items[]=['tenant'=>$tenant,'department'=>(int)$dept['id'],'year'=>$year,'cycle'=>$cycle,'to'=>implode(', ',$to),'cc'=>$cc,'subject'=>$subject,'body'=>$body];
            }
        }
        return $items;
    }

    private function deliver(array $item): string
    {
        try {
            $s=$this->pdo->prepare('INSERT IGNORE INTO budget_reminder_deliveries (tenant_id,department_id,year,cycle_key,status,recipients,created_at) VALUES (?,?,?,?,?,?,?)');
            $s->execute([$item['tenant'],$item['department'],$item['year'],$item['cycle'],'sending',mb_substr(trim($item['to'].($item['cc']!==''?', '.$item['cc']:'')),0,1000),date('Y-m-d H:i:s')]);
            if ($s->rowCount()!==1) return 'skipped';
        } catch (Throwable $e) {
            error_log('Budget-Erinnerung nicht reserviert: '.$e->getMessage());
            return 'failed';
        }
        $status=$this->mail->send($item['tenant'],$item['to'],$item['subject'],$item['body'],$item['cc']);
        $this->pdo->prepare('UPDATE budget_reminder_deliveries SET status=? WHERE department_id=? AND year=? AND cycle_key=?')->execute([$status==='sent'?'sent':'failed',$item['department'],$item['year'],$item['cycle']]);
        return $status==='sent'?'sent':'failed';
    }
}
