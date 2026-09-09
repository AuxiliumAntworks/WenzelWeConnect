<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class LeadResponsibleNotificationService
{
    public static function notify(PDO $pdo, int $leadId, ?int $actorId, string $changeText, ?MailTransport $transport = null, bool $created = false): void {
        $customerRecipients=CustomerActivityNotificationService::notify($pdo,$created?'customer_lead_created':'customer_lead_changed',$leadId,$actorId,$changeText,$transport);
        try {
            $actorId = (int)($actorId ?: 0);
            if ($leadId < 1 || $actorId < 1) { return; }
            $lead = \App\Services\LeadDataService::find($pdo, $leadId);
            $responsibleId = (int)($lead['responsible_user_id'] ?? 0);
            $responsibleEmail = trim((string)($lead['user_email'] ?? ''));
            if ($responsibleId < 1 || $responsibleId === $actorId || !filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL)) { return; }
    
            if (in_array(strtolower($responsibleEmail),$customerRecipients,true)) { return; }
            if (!UserNotificationPreferenceService::enabled($pdo,$responsibleId,'lead_responsible_changed')) { return; }
            $actorStmt=$pdo->prepare('SELECT id,name,email,username FROM users WHERE id=:id LIMIT 1');
            $actorStmt->execute([':id'=>$actorId]);$actor=$actorStmt->fetch() ?: [];

            $subjectTemplate = OfferSettingStore::get($pdo, 'lead_responsible_update_subject', 'Neuerung bei Lead: {customer.name} · {lead.subject}');
            $bodyTemplate = OfferSettingStore::get($pdo, 'lead_responsible_update_body', 'Hallo {responsible.name},
    
    bei einem Lead, für den Sie verantwortlich sind, gibt es eine Neuerung.
    
    Kunde: {customer.name}
    Lead: {lead.subject}
    Bearbeitet von: {user.name}
    Änderung: {lead.change}
    
    Lead im System: {lead.url}
    
    Freundliche Grüße
    Wenzel Kalkulation');
    
            $map = \App\Services\LeadMailTemplateDataService::values($lead, $actor, $changeText);
            $subject = trim(strtr(\App\Services\MailEditorService::plain($subjectTemplate), $map));
            if ($subject === '') { $subject = 'Neuerung bei Lead: '.(string)($lead['subject'] ?? ('#'.$leadId)); }
            $body = \App\Services\MailBadgeService::withBadge(\App\Services\LeadMailTemplateService::html($bodyTemplate, $lead, $actor, $changeText), \App\Services\MailBadgeService::value('lead_responsible_update_eyebrow'));
            $body = \App\Services\MailEditorService::plainFromHtml($body);
            [$fromEmail, $fromName, $reply] = \App\Services\MailSenderService::context($actor);
            $bcc = trim((string)OfferSettingStore::get($pdo, 'offer_mail_archive_bcc', ''));
            $status = 'failed';
            $error = '';
            try {
                if (!\App\Services\MailDeliveryService::text($responsibleEmail, $subject, $body, $fromEmail, $fromName, $reply, '', $bcc, true, null, $transport)) {
                    throw new RuntimeException('Mail konnte nicht übergeben werden.');
                }
                $status = 'sent';
                Audit::log('lead.responsible_notification.sent', $actorId, 'lead', (string)$leadId, ['to'=>$responsibleEmail,'change'=>$changeText]);
            } catch (Throwable $mailError) {
                $error = $mailError->getMessage();
                Audit::log('lead.responsible_notification.failed', $actorId, 'lead', (string)$leadId, ['to'=>$responsibleEmail,'error'=>$error]);
            }
            if (DatabaseSchema::tableExists($pdo, 'lead_mail_log')) {
                $log = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,created_at) VALUES (:lead_id,:sent_by,:to_email,:cc_email,:subject,:body,:attachments,:status,:error,NOW())');
                $log->execute([':lead_id'=>$leadId,':sent_by'=>$actorId,':to_email'=>$responsibleEmail,':cc_email'=>'',':subject'=>$subject,':body'=>$bodyTemplate,':attachments'=>'',':status'=>$status,':error'=>$error]);
            }
        } catch (Throwable $ignored) {
            // Benachrichtigung darf den fachlichen Lead-Speichervorgang nie blockieren.
        }
    }
}
