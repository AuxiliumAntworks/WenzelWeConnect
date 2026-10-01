<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use PDO;
use Throwable;

final class TenderPortalReminderService
{
    /** A short database lease prevents overlapping cron runs from delivering the same reminder. */
    public function run(PDO $pdo,?callable $deliver=null,?DateTimeImmutable $now=null): array
    {
        if(\App\Tenancy\TenantTenderMode::enabled())return (new \App\Tenancy\TenantTenderReminderWorker($pdo))->run('portal',$now);
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $result=['sent'=>0,'failed'=>0,'skipped'=>0];
        if (!TenderPortalService::ready($pdo)) { return $result+['migration_required'=>true]; }
        $now??=new DateTimeImmutable();$stamp=$now->format('Y-m-d H:i:s');$today=$now->format('Y-m-d');
        $stmt=$pdo->prepare('SELECT id FROM tender_portals WHERE is_active=1 AND login_interval_days IS NOT NULL AND next_login_due<=:today AND (mail_sent_for IS NULL OR mail_sent_for<>next_login_due) AND (mail_retry_at IS NULL OR mail_retry_at<=:now) ORDER BY next_login_due,id LIMIT 50');
        $stmt->execute([':today'=>$today,':now'=>$stamp]);$ids=$stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $token=bin2hex(random_bytes(16));
            $claim=$pdo->prepare('UPDATE tender_portals SET mail_claim_token=:token,mail_retry_at=:lease WHERE id=:id AND is_active=1 AND login_interval_days IS NOT NULL AND next_login_due<=:today AND (mail_sent_for IS NULL OR mail_sent_for<>next_login_due) AND (mail_retry_at IS NULL OR mail_retry_at<=:now)');
            $claim->execute([':token'=>$token,':lease'=>$now->modify('+15 minutes')->format('Y-m-d H:i:s'),':id'=>$id,':today'=>$today,':now'=>$stamp]);
            if (!$claim->rowCount()) { $result['skipped']++;continue; }
            try {
                $row=(new TenderPortalService())->find($pdo,(int)$id);
                if ($row['mail_claim_token']!==$token) { $result['skipped']++;continue; }
                $userStmt=$pdo->prepare('SELECT * FROM users WHERE id=:id');$userStmt->execute([':id'=>$row['responsible_user_id']]);$user=$userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                if (!UserNotificationPreferenceService::active($user) || !filter_var($user['email'] ?? '',FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('recipient_unavailable'); }
                if (!UserNotificationPreferenceService::enabled($pdo,(int)$row['responsible_user_id'],'tender_portal_login')) {
                    $skip=$pdo->prepare('UPDATE tender_portals SET mail_claim_token=NULL,mail_retry_at=:retry,mail_error=:error WHERE id=:id AND mail_claim_token=:token');
                    $skip->execute([':retry'=>$now->modify('+1 day')->format('Y-m-d H:i:s'),':error'=>'E-Mail-Erinnerung in den Benutzereinstellungen deaktiviert.',':id'=>$id,':token'=>$token]);$result['skipped']++;continue;
                }
                $message=self::message($row);
                $sent=$deliver?$deliver((string)$user['email'],$message['subject'],$message['body']):self::deliver((string)$user['email'],$message);
                if (!$sent) { throw new \RuntimeException('delivery_failed'); }
                $update=$pdo->prepare('UPDATE tender_portals SET mail_sent_for=next_login_due,mail_sent_at=:now,mail_claim_token=NULL,mail_retry_at=NULL,mail_error=NULL WHERE id=:id AND mail_claim_token=:token');
                $update->execute([':now'=>$stamp,':id'=>$id,':token'=>$token]);$result['sent']++;
            } catch (Throwable) {
                $update=$pdo->prepare('UPDATE tender_portals SET mail_claim_token=NULL,mail_retry_at=:retry,mail_error=:error WHERE id=:id AND mail_claim_token=:token');
                $update->execute([':retry'=>$now->modify('+1 hour')->format('Y-m-d H:i:s'),':error'=>'Erinnerung konnte nicht gesendet werden. Empfänger und Mailversand prüfen.',':id'=>$id,':token'=>$token]);$result['failed']++;
            }
        }
        return $result;
    }

    public static function message(array $row): array
    {
        $path='/system/tenders/portals?id='.(int)$row['id'].'#portal-editor';
        $link=is_callable('App\\Services\\ApplicationUrlService::absoluteAdmin')?\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, $path):$path;
        return ['subject'=>'Portal-Login fällig: '.str_replace(["\r","\n"],' ',(string)$row['name']),
            'body'=>"Bitte melden Sie sich im Ausschreibungsportal an, damit der Zugang aktiv bleibt.\n\nPortal: ".$row['name']."\nKunde: ".$row['customer_name']."\nLogin fällig seit: ".$row['next_login_due']."\nPortal öffnen: ".$row['url']."\n\nNach erfolgreichem Login in WeConnect „Login durchgeführt“ bestätigen:\n".$link];
    }

    private static function deliver(string $email,array $message): bool
    {
        [$from,$name,$reply]=MailSenderService::context([]);
        return MailDeliveryService::text($email,$message['subject'],$message['body'],$from,$name,$reply);
    }
}
