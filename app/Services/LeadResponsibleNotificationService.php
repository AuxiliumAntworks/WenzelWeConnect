<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class LeadResponsibleNotificationService
{
    public static function notify(PDO $pdo, int $leadId, ?int $actorId, string $changeText, ?MailTransport $transport = null, bool $created = false, ?array $before = null): void {
        if ($before !== null && !LeadChangeSnapshotService::changed($pdo, $leadId, $before)) return;
        $salesUserRecipients=CustomerActivityNotificationService::notify($pdo,$created?'customer_lead_created':'customer_lead_changed',$leadId,$actorId,$changeText,$transport);
        try {
            $actorId = (int)($actorId ?: 0);
            if ($leadId < 1 || $actorId < 1) { return; }
            $lead = \App\Services\LeadDataService::find($pdo, $leadId,\App\Tenancy\LeadRecordAccess::forRecord($pdo,$actorId,$leadId));
            $responsibleId = (int)($lead['responsible_user_id'] ?? 0);
            $responsibleEmail = trim((string)($lead['user_email'] ?? ''));
            if ($responsibleId < 1 || $responsibleId === $actorId || !filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL)) { return; }
    
            if(!LeadNotificationMessageService::visible($pdo,$leadId,$responsibleId))return;
            if (in_array(strtolower($responsibleEmail),$salesUserRecipients,true)) { return; }
            if (!UserNotificationPreferenceService::enabled($pdo,$responsibleId,'lead_responsible_changed')) { return; }
            $actorStmt=$pdo->prepare('SELECT id,name,email,username FROM users WHERE id=:id LIMIT 1');
            $actorStmt->execute([':id'=>$actorId]);$actor=$actorStmt->fetch() ?: [];

            $subjectTemplate = OfferSettingStore::get($pdo, 'lead_responsible_update_subject', 'Neuerung bei Lead: {customer.name} · {lead.subject}', TenantMailTemplateStore::forRecord($pdo, $lead));
            $bodyTemplate = OfferSettingStore::get($pdo, 'lead_responsible_update_body', 'Hallo {responsible.name},
    
    bei einem Lead, für den Sie verantwortlich sind, gibt es eine Neuerung.
    
    Kunde: {customer.name}
    Lead: {lead.subject}
    Bearbeitet von: {user.name}
    Änderung: {lead.change}
    
    Lead im System: {lead.url}
    
    Freundliche Grüße
    Wenzel Kalkulation', TenantMailTemplateStore::forRecord($pdo, $lead));
    
            $map = \App\Services\LeadMailTemplateDataService::values($lead, $actor, $changeText);
            $subject = trim(MailEditorService::plainWithMap($subjectTemplate, $map));
            if ($subject === '') { $subject = 'Neuerung bei Lead: '.(string)($lead['subject'] ?? ('#'.$leadId)); }
            $body = \App\Services\MailBadgeService::withBadge(\App\Services\LeadMailTemplateService::html($bodyTemplate, $lead, $actor, $changeText), \App\Services\MailBadgeService::value('lead_responsible_update_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $lead), $pdo));
            $body = MailFooterService::attach($body, 'lead_responsible_update', TenantMailTemplateStore::forRecord($pdo, $lead), $pdo);
            $body = \App\Services\MailEditorService::plainFromHtml($body);
            [$fromEmail, $fromName, $reply] = \App\Services\MailSenderService::context($actor);
            $bcc = trim((string)OfferSettingStore::get($pdo, 'offer_mail_archive_bcc', ''));
            LeadNotificationQueueService::enqueue($pdo, $leadId, $responsibleId, 'lead_responsible_changed', $actorId, $changeText, [
                'to'=>$responsibleEmail, 'subject'=>$subject, 'body'=>$body,
                'from_email'=>$fromEmail, 'from_name'=>$fromName, 'reply_to'=>$reply, 'bcc'=>$bcc,
            ]);
        } catch (Throwable $error) {
            error_log('Lead notification queue failed: '.$error->getMessage());
            // Benachrichtigung darf den fachlichen Lead-Speichervorgang nie blockieren.
        }
    }
}
