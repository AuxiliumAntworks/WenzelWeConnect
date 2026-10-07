<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;
use Throwable;

/** One pending digest per lead and email; the lead row serializes enqueue and delivery. */
final class LeadNotificationQueueService
{
    private const CHANGE_MARKER = '{{lead_digest_changes}}';

    public static function enqueue(PDO $pdo, int $leadId, int $userId, string $event, ?int $actorId,
        string $change, array $mail, ?int $now = null): void
    {
        if ($pdo->inTransaction()) throw new RuntimeException('Lead notifications must be queued after the business transaction.');
        $now ??= time();
        $email = strtolower(trim($mail['to']));
        $change = trim($change) ?: 'Lead aktualisiert.';
        $mail['body'] = str_contains($mail['body'], $change)
            ? str_replace($change, self::CHANGE_MARKER, $mail['body'])
            : $mail['body']."\n\n".self::CHANGE_MARKER;
        $pdo->beginTransaction();
        try {
            self::lockLead($pdo, $leadId);
            if(\App\Tenancy\LeadTenantMode::enabled()) {
                if(!LeadNotificationMessageService::visible($pdo,$leadId,$userId)){$pdo->commit();return;}
                $mail=LeadNotificationMessageService::build($pdo,$leadId,$userId,$event,$actorId,self::CHANGE_MARKER);
                $email=strtolower(trim($mail['to']));
            }
            $find = $pdo->prepare('SELECT changes_json FROM lead_notification_queue WHERE lead_id=? AND recipient_email=?');
            $find->execute([$leadId, $email]);
            $previous = $find->fetchColumn();
            $changes = $previous === false ? [] : json_decode((string)$previous, true, 512, JSON_THROW_ON_ERROR);
            if (!in_array($change, $changes, true)) $changes[] = $change;
            $values = [$userId, $event, $actorId, json_encode($mail, JSON_THROW_ON_ERROR), json_encode($changes, JSON_THROW_ON_ERROR), date('Y-m-d H:i:s', $now + 300), $leadId, $email];
            if ($previous !== false) {
                $pdo->prepare('UPDATE lead_notification_queue SET recipient_user_id=?,event=?,actor_id=?,payload_json=?,changes_json=?,due_at=? WHERE lead_id=? AND recipient_email=?')->execute($values);
            } else {
                $pdo->prepare('INSERT INTO lead_notification_queue (recipient_user_id,event,actor_id,payload_json,changes_json,due_at,lead_id,recipient_email) VALUES (?,?,?,?,?,?,?,?)')->execute($values);
            }
            // A change delays all pending recipients of this lead, including retry rows.
            $pdo->prepare('UPDATE lead_notification_queue SET due_at=? WHERE lead_id=?')->execute([date('Y-m-d H:i:s', $now + 300), $leadId]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public static function process(PDO $pdo, ?MailTransport $transport = null, ?int $now = null, int $limit = 25): array
    {
        if ($pdo->inTransaction()) throw new RuntimeException('Notification worker requires its own transaction.');
        $now ??= time();
        $cutoff = date('Y-m-d H:i:s', $now);
        $find = $pdo->prepare('SELECT DISTINCT lead_id FROM lead_notification_queue WHERE due_at<=? ORDER BY lead_id LIMIT '.max(1, min(100, $limit)));
        $find->execute([$cutoff]);
        $leadIds = $find->fetchAll(PDO::FETCH_COLUMN);
        $result = ['sent'=>0, 'failed'=>0, 'skipped'=>0];
        foreach ($leadIds as $leadId) {
            $pdo->beginTransaction();
            try {
                $lead = self::lockLead($pdo, (int)$leadId);
                $rows = $pdo->prepare('SELECT * FROM lead_notification_queue WHERE lead_id=? ORDER BY recipient_email');
                $rows->execute([$leadId]);
                $pending = $rows->fetchAll(PDO::FETCH_ASSOC);
                // Recheck after locking: a save may have postponed this digest.
                if (array_filter($pending, fn(array $row): bool => $row['due_at'] > $cutoff)) {
                    $pdo->commit();
                    continue;
                }
                foreach ($pending as $row) {
                    $delete = $pdo->prepare('DELETE FROM lead_notification_queue WHERE lead_id=? AND recipient_email=?');
                    $key = [$leadId, $row['recipient_email']];
                    $user = $pdo->prepare('SELECT * FROM users WHERE id=?');
                    $user->execute([$row['recipient_user_id']]);
                    $recipient = $user->fetch(PDO::FETCH_ASSOC) ?: [];
                    if (!$lead || !LeadNotificationMessageService::visible($pdo,(int)$leadId,(int)$row['recipient_user_id']) || !empty($lead['deleted_at']) || !$recipient || !self::stillResponsible($pdo, $lead, $row) || !UserNotificationPreferenceService::active($recipient)
                        || strtolower(trim((string)($recipient['email'] ?? ''))) !== $row['recipient_email']
                        || !UserNotificationPreferenceService::enabled($pdo, (int)$row['recipient_user_id'], $row['event'])) {
                        $delete->execute($key);
                        $result['skipped']++;
                        continue;
                    }
                    try {
                        $mail = json_decode($row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
                        $changes = json_decode($row['changes_json'], true, 512, JSON_THROW_ON_ERROR);
                        $summary = "Zusammengefasste Änderungen:\n• ".implode("\n• ", $changes);
                        if(\App\Tenancy\LeadTenantMode::enabled())$mail=LeadNotificationMessageService::build($pdo,(int)$leadId,(int)$row['recipient_user_id'],$row['event'],$row['actor_id']?(int)$row['actor_id']:null,self::CHANGE_MARKER);
                        $body = str_replace(self::CHANGE_MARKER, $summary, $mail['body']);
                        if (!(\App\Tenancy\LeadTenantMode::enabled()?LeadNotificationMessageService::send($pdo,$mail,$body,$transport):((int)($mail['tenant_id']??0)>0?\App\Tenancy\TenantMailDelivery::send($pdo,(int)$mail['tenant_id'],new MailMessage($mail['to'],$mail['subject'],$body,'','','','','',false)):MailDeliveryService::text($mail['to'], $mail['subject'], $body, $mail['from_email'], $mail['from_name'], $mail['reply_to'], '', $mail['bcc'] ?? '', false, null, $transport)))) {
                            throw new RuntimeException('Mail konnte nicht übergeben werden.');
                        }
                        $delete->execute($key);
                        $result['sent']++;
                        self::logDelivery($pdo, $row, $mail, $body);
                        Audit::log('lead.notification_digest.sent', $row['actor_id'] ? (int)$row['actor_id'] : null, 'lead', (string)$leadId, ['to'=>$row['recipient_email'], 'changes'=>count($changes)]);
                    } catch (Throwable $error) {
                        $pdo->prepare('UPDATE lead_notification_queue SET attempts=attempts+1,last_error=?,due_at=? WHERE lead_id=? AND recipient_email=?')
                            ->execute([mb_substr($error->getMessage(),0,2000), date('Y-m-d H:i:s', $now + 300), ...$key]);
                        $result['failed']++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        }
        return $result;
    }

    private static function logDelivery(PDO $pdo, array $row, array $mail, string $body): void
    {
        // Logging failures must never turn a successfully delivered digest into a retry.
        try {
            if (!DatabaseSchema::tableExists($pdo, 'lead_mail_log')) return;
            $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$row['lead_id'],$row['actor_id'],$mail['to'],'',$mail['subject'],$body,'','sent','',date('Y-m-d H:i:s')]);
        } catch (Throwable $error) { error_log('Lead digest delivery log failed: '.$error->getMessage()); }
    }

    private static function stillResponsible(PDO $pdo, array $lead, array $row): bool
    {
        if ($row['event'] === 'lead_responsible_changed') return (int)($lead['responsible_user_id'] ?? 0) === (int)$row['recipient_user_id'];
        $payload=json_decode((string)($row['payload_json']??''),true);
        $binding=\App\Tenancy\NewsletterTenantScope::binding($pdo);
        if((int)($payload['tenant_id']??0)>0 && (int)($binding['is_active']??0))return \App\Tenancy\TenantNewsletterLeadNotification::stillResponsible($pdo,$lead,$row,(int)$payload['tenant_id']);
        $stmt = $pdo->prepare('SELECT default_sales_contact_id FROM customers WHERE id=?');
        $stmt->execute([$lead['customer_id']]);
        $contactId = (int)$stmt->fetchColumn();
        if (!OfferContactRoleService::isValid($pdo, $contactId, 'sales')) return false;
        foreach (UserNotificationPreferenceService::usersForContact($pdo, $contactId) as $user) {
            if ((int)$user['id'] === (int)$row['recipient_user_id']) return true;
        }
        return false;
    }

    private static function lockLead(PDO $pdo, int $leadId): array
    {
        $query = $pdo->prepare('SELECT * FROM leads WHERE id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute([$leadId]);
        return $query->fetch(PDO::FETCH_ASSOC) ?: [];
    }
}
