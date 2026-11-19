<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

/**
 * Plain-text notifications of the budget planning via the tenant's mail transport (system mailbox):
 * closing → notification address (budget settings), reopening → assigned users of the department.
 * Links stay readable URLs (plain text, no HTML buttons possible).
 */
final class BudgetNotificationService
{
    /** @var null|\Closure(int,MailMessage):bool test seam; null = tenant delivery */
    public function __construct(private readonly PDO $pdo, private readonly ?\Closure $deliver=null) {}

    public function closed(int $tenant,int $department,int $year,int $actor): string
    {
        $info=$this->info($tenant,$department,$actor);
        if ($info===null) return 'skipped';
        $to=trim((string)$this->setting($tenant,'notify_email'));
        if ($to==='') return 'skipped';
        $subject='Budget '.$year.' abgeschlossen: '.$info['department'];
        $body="Das Budget ".$year." wurde final abgeschlossen.\n\nBudget-Abteilung: ".$info['department']."\nAbgeschlossen von: ".$info['actor']."\nZeitpunkt: ".date('d.m.Y H:i')."\n\nBudget ansehen:\n".$info['base'].self::url($department,$year)."\n";
        return $this->send($tenant,$to,$subject,$body);
    }

    public function reopened(int $tenant,int $department,int $year,int $actor,string $reason): string
    {
        $info=$this->info($tenant,$department,$actor);
        if ($info===null) return 'skipped';
        $recipients=$this->assignedEmails($department);
        if (!$recipients) return 'skipped';
        $subject='Budget '.$year.' wieder geöffnet: '.$info['department'];
        $body="Das Budget ".$year." wurde zur weiteren Bearbeitung wieder geöffnet.\n\nBudget-Abteilung: ".$info['department']."\nGeöffnet von: ".$info['actor'].($reason!==''?"\nBegründung: ".$reason:'')."\n\nBitte die Eingaben prüfen und das Budget erneut final abschließen:\n".$info['base'].self::url($department,$year)."\n";
        return $this->send($tenant,implode(', ',$recipients),$subject,$body);
    }

    /** Relative URL of the department page. */
    public static function url(int $department,int $year): string
    {
        return '/system/controlling/budget/department?id='.$department.'&year='.$year;
    }

    /** E-mail addresses of the active users assigned to the department. */
    public function assignedEmails(int $department): array
    {
        $s=$this->pdo->prepare("SELECT u.email FROM budget_department_users du JOIN users u ON u.id=du.user_id WHERE du.department_id=? AND u.status='active' AND u.email<>'' ORDER BY u.name");
        $s->execute([$department]);
        return array_values(array_unique(array_filter(array_map('strval',$s->fetchAll(PDO::FETCH_COLUMN)),static fn(string $e)=>filter_var($e,FILTER_VALIDATE_EMAIL)!==false)));
    }

    public function base(int $tenant): string
    {
        $s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=?');$s->execute([$tenant]);
        $domain=trim((string)$s->fetchColumn());
        return $domain!==''?'https://'.$domain:'';
    }

    public function send(int $tenant,string $to,string $subject,string $body,string $cc=''): string
    {
        try {
            $message=new MailMessage($to,str_replace(["\r","\n"],' ',$subject),$body,'','','',$cc,tenantId:$tenant);
            $sent=$this->deliver?($this->deliver)($tenant,$message):MailDeliveryService::forTenant($this->pdo,$tenant,$message);
            return $sent?'sent':'failed';
        } catch (Throwable $e) {
            error_log('Budget-Mail nicht versendet: '.$e->getMessage());
            return 'failed';
        }
    }

    private function info(int $tenant,int $department,int $actor): ?array
    {
        $s=$this->pdo->prepare('SELECT number,name FROM budget_departments WHERE id=? AND tenant_id=?');$s->execute([$department,$tenant]);
        $d=$s->fetch(PDO::FETCH_ASSOC);
        if (!$d) return null;
        $s=$this->pdo->prepare('SELECT name FROM users WHERE id=?');$s->execute([$actor]);
        return ['department'=>$d['number'].' – '.$d['name'],'actor'=>(string)($s->fetchColumn() ?: 'Unbekannt'),'base'=>$this->base($tenant)];
    }

    private function setting(int $tenant,string $column): mixed
    {
        $s=$this->pdo->prepare('SELECT '.$column.' FROM budget_settings WHERE tenant_id=?');$s->execute([$tenant]);
        return $s->fetchColumn();
    }
}
