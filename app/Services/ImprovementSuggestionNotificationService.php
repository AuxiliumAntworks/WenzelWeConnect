<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class ImprovementSuggestionNotificationService
{
    public static function sysadminRecipients(PDO $pdo): array {
        $stmt = $pdo->query('SELECT DISTINCT LOWER(TRIM(u.email)) AS email
            FROM users u
            JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id
            WHERE u.status="active" AND (LOWER(r.code)="sysadmin" OR LOWER(r.name)="sysadmin") AND TRIM(COALESCE(u.email,""))<>""
            ORDER BY email');
        $recipients = [];
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $email) {
            $email = trim((string)$email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $recipients[$email] = $email; }
        }
        return array_values($recipients);
    }

    public static function sysadmins(PDO $pdo, array $suggestion, ?MailTransport $transport=null, array $context=[]): array {
        $suggestionId = (int)($suggestion['id'] ?? 0);
        $recipients = self::sysadminRecipients($pdo);
        if ($recipients) {
            $recipients=array_values(array_filter($recipients,static fn(string $email): bool=>UserNotificationPreferenceService::allowsEmail($pdo,$email,'improvement_received')));
            if (!$recipients) { return ['sent'=>false,'skipped'=>true,'recipients'=>[],'error'=>'E-Mail vom Empfänger deaktiviert.']; }
        }
        $recipientText = implode(', ', $recipients);
        $error = '';
        $sent = false;
        try {
            if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
            if (!$recipients) { throw new RuntimeException('Es ist kein aktiver Sysadmin mit gültiger E-Mail-Adresse vorhanden.'); }
            $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
            $category = (string)($suggestion['category'] ?? 'improvement');
            $categoryLabel = $categoryLabels[$category] ?? 'Verbesserung';
            $subjectText = trim((string)($suggestion['subject'] ?? 'Verbesserungsvorschlag'));
            $senderName = trim((string)($suggestion['user_name'] ?? '')) ?: 'Unbekannter Benutzer';
            $senderEmail = trim((string)($suggestion['user_email'] ?? ''));
            $pageUrl = ImprovementSuggestionUrlService::page((string)($suggestion['page_url'] ?? ''), (string)($context['host'] ?? ''));
            $referrerUrl = ImprovementSuggestionUrlService::referrer((string)($suggestion['referrer_url'] ?? ''));
            $detailUrl = ImprovementSuggestionUrlService::adminDetail($pdo, (array)($context['server'] ?? ['HTTP_HOST'=>$context['host'] ?? 'weconnect.wenzel-logistics.com']), $suggestionId);
            $mailSubject = '[WeConnect #'.$suggestionId.'] '.$categoryLabel.': '.$subjectText;
            $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
                .'<h2 style="margin-top:0">Neuer Verbesserungsvorschlag</h2>'
                .'<p><strong>Kategorie:</strong> '.e($categoryLabel).'<br><strong>Erfasst von:</strong> '.e($senderName).($senderEmail !== '' ? ' &lt;'.e($senderEmail).'&gt;' : '').'<br><strong>Formularseite:</strong> '.($pageUrl !== '' ? '<a href="'.e($pageUrl).'">'.e($pageUrl).'</a>' : '—').'<br><strong>Vorherige Seite:</strong> '.($referrerUrl !== '' ? '<a href="'.e($referrerUrl).'">'.e($referrerUrl).'</a>' : 'nicht vom Browser übermittelt').'</p>'
                .'<div style="padding:14px 16px;background:#f5f7f9;border-radius:12px"><strong>'.e($subjectText).'</strong><div style="margin-top:8px">'.nl2br(e((string)($suggestion['description'] ?? ''))).'</div></div>'
                .'<p><strong>Screenshot:</strong> '.(!empty($suggestion['screenshot_path']) ? 'vorhanden' : 'nicht vorhanden').'</p>'
                .'<p><a href="'.e($detailUrl).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:800;padding:11px 16px;border-radius:9px">Vorschlag in WeConnect öffnen</a></p>'
                .'</div>';
            $fromEmail = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
            $fromName = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
            $replyTo = filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
                ? $senderEmail
                : trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_reply_to', $fromEmail));
            if (!\App\Services\MailDeliveryService::text($recipientText, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true, transportAdapter:$transport)) {
                throw new RuntimeException('Der konfigurierte Mailversand hat die Nachricht nicht angenommen.');
            }
            $sent = true;
        } catch (Throwable $mailError) {
            $error = mb_substr($mailError->getMessage(), 0, 4000, 'UTF-8');
            error_log('Improvement suggestion notification failed for #'.$suggestionId.': '.$error);
        }
    
        if ($suggestionId > 0
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'notification_recipients')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'notification_sent_at')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'notification_error')) {
            $update = $pdo->prepare('UPDATE improvement_suggestions
                SET notification_recipients=:recipients,
                    notification_sent_at='.($sent ? 'NOW()' : 'NULL').',
                    notification_error=:error,
                    updated_at=NOW()
                WHERE id=:id');
            $update->execute([
                ':recipients'=>$recipientText !== '' ? mb_substr($recipientText, 0, 2000, 'UTF-8') : null,
                ':error'=>$error !== '' ? $error : null,
                ':id'=>$suggestionId,
            ]);
        }
        Audit::log(
            $sent ? 'improvement_suggestion.notification_sent' : 'improvement_suggestion.notification_failed',
            $context['actor_id'] ?? null,
            'improvement_suggestion',
            (string)$suggestionId,
            ['recipients'=>$recipients, 'error'=>$error]
        );
        return ['sent'=>$sent, 'recipients'=>$recipients, 'error'=>$error];
    }

    public static function submitter(PDO $pdo, array $suggestion, ?MailTransport $transport=null, array $context=[]): array {
        // GM-5 (28.11.2026, Nutzerentscheidung A8): Bestätigung mit Absender, Archiv-BCC und Rahmen des Mandanten des Einreichers.
        $tenant = (int)($suggestion['tenant_id'] ?? 0);
        if ($tenant > 0 && TenantMailTemplateStore::explicitTenant($pdo) !== $tenant) {
            return TenantMailTemplateStore::within($pdo, $tenant, static fn(): array => self::submitter($pdo, $suggestion, $transport, $context));
        }
        $suggestionId = (int)($suggestion['id'] ?? 0);
        $recipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
        if (!UserNotificationPreferenceService::allowsEmail($pdo,$recipient,'improvement_confirmation')) { return ['sent'=>false,'skipped'=>true,'recipient'=>$recipient,'error'=>'E-Mail vom Empfänger deaktiviert.']; }
        $error = '';
        $sent = false;
        try {
            if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Der einreichende Benutzer besitzt keine gültige E-Mail-Adresse.'); }
            $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
            $categoryLabel = $categoryLabels[(string)($suggestion['category'] ?? 'improvement')] ?? 'Verbesserung';
            $subjectText = trim((string)($suggestion['subject'] ?? 'Verbesserungsvorschlag'));
            $senderName = trim((string)($suggestion['user_name'] ?? ''));
            $mailSubject = '[WeConnect #'.$suggestionId.'] Eingangsbestätigung: '.$subjectText;
            $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
                .'<h2 style="margin-top:0">Vielen Dank für Ihren Verbesserungsvorschlag</h2>'
                .($senderName !== '' ? '<p>Hallo '.e($senderName).',</p>' : '')
                .'<p>Ihr Hinweis wurde erfolgreich in WeConnect erfasst und an die Systemadministration weitergeleitet.</p>'
                .'<p><strong>Referenz:</strong> #'.$suggestionId.'<br><strong>Kategorie:</strong> '.e($categoryLabel).'</p>'
                .'<div style="padding:14px 16px;background:#f5f7f9;border-radius:12px"><strong>'.e($subjectText).'</strong><div style="margin-top:8px">'.nl2br(e((string)($suggestion['description'] ?? ''))).'</div></div>'
                .'<p style="color:#667085">Bitte verwenden Sie die Referenz #'.$suggestionId.' bei Rückfragen.</p>'
                .'</div>';
            $fromEmail = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
            $fromName = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
            $replyTo = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_reply_to', $fromEmail));
            if (!\App\Services\MailDeliveryService::text($recipient, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true, transportAdapter:$transport)) {
                throw new RuntimeException('Der konfigurierte Mailversand hat die Eingangsbestätigung nicht angenommen.');
            }
            $sent = true;
        } catch (Throwable $mailError) {
            $error = mb_substr($mailError->getMessage(), 0, 4000, 'UTF-8');
            error_log('Improvement suggestion submitter confirmation failed for #'.$suggestionId.': '.$error);
        }
    
        if ($suggestionId > 0
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'confirmation_recipient')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'confirmation_sent_at')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'confirmation_error')) {
            $update = $pdo->prepare('UPDATE improvement_suggestions
                SET confirmation_recipient=:recipient,
                    confirmation_sent_at='.($sent ? 'NOW()' : 'NULL').',
                    confirmation_error=:error,
                    updated_at=NOW()
                WHERE id=:id');
            $update->execute([
                ':recipient'=>$recipient !== '' ? mb_substr($recipient, 0, 190, 'UTF-8') : null,
                ':error'=>$error !== '' ? $error : null,
                ':id'=>$suggestionId,
            ]);
        }
        Audit::log(
            $sent ? 'improvement_suggestion.confirmation_sent' : 'improvement_suggestion.confirmation_failed',
            $context['actor_id'] ?? null,
            'improvement_suggestion',
            (string)$suggestionId,
            ['recipient'=>$recipient, 'error'=>$error]
        );
        return ['sent'=>$sent, 'recipient'=>$recipient, 'error'=>$error];
    }
}
