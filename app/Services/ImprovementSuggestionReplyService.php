<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;
use App\Auth\Auth;
use App\Core\Audit;

final class ImprovementSuggestionReplyService
{
public static function ensureSchema(PDO $pdo): void {
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'improvement_suggestion_replies')) { return; }
    $pdo->exec("CREATE TABLE IF NOT EXISTS improvement_suggestion_replies (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        suggestion_id BIGINT UNSIGNED NOT NULL,
        sender_user_id INT UNSIGNED NULL,
        sender_name VARCHAR(190) NULL,
        sender_email VARCHAR(190) NULL,
        recipient_email VARCHAR(190) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        body_text MEDIUMTEXT NOT NULL,
        status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        error_message TEXT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        INDEX idx_improvement_suggestion_replies_suggestion (suggestion_id, created_at),
        INDEX idx_improvement_suggestion_replies_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

public static function send(PDO $pdo, array $suggestion, string $subject, string $message, array $uploads = [], ?MailTransport $transport = null, ?ImprovementReplyImageService $imageService = null): array {
    // GM-5 (28.11.2026, Nutzerentscheidung A8): Antwort mit Absender, Archiv-BCC und Rahmen des Mandanten des Einreichers.
    $replyTenant = (int)($suggestion['tenant_id'] ?? 0);
    if ($replyTenant > 0 && TenantMailTemplateStore::explicitTenant($pdo) !== $replyTenant) {
        return TenantMailTemplateStore::within($pdo, $replyTenant, static fn() => self::send($pdo, $suggestion, $subject, $message, $uploads, $transport, $imageService));
    }
    $suggestionId = (int)($suggestion['id'] ?? 0);
    $recipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
    $subject = trim((string)(preg_replace('/[\r\n]+/u', ' ', $subject) ?? $subject));
    $message = trim($message);
    $imageService ??= new ImprovementReplyImageService();
    $images = [];
    $replyId = 0;
    $sent = false;
    $error = '';
    $currentUser = Auth::user() ?: [];
    $senderUserId = (int)($currentUser['id'] ?? current_user_id() ?? 0);
    $senderName = trim((string)($currentUser['name'] ?? '')) ?: 'Systemadministration';
    $senderEmail = strtolower(trim((string)($currentUser['email'] ?? '')));

    try {
        if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Der Absender besitzt keine gültige E-Mail-Adresse.'); }
        if ($subject === '') { throw new RuntimeException('Bitte einen Betreff eingeben.'); }
        if (mb_strlen($subject, 'UTF-8') > 190) { throw new RuntimeException('Der Betreff darf höchstens 190 Zeichen enthalten.'); }
        if ($message === '') { throw new RuntimeException('Bitte eine Antwort eingeben.'); }
        if (mb_strlen($message, 'UTF-8') > 20000) { throw new RuntimeException('Die Antwort darf höchstens 20.000 Zeichen enthalten.'); }

        self::ensureSchema($pdo);
        $preparedImages = $imageService->fromUploads($uploads);
        if ($preparedImages && !$imageService->ready($pdo)) { throw new RuntimeException('Für Antwortbilder muss Migration 322 ausgeführt werden.'); }
        $images = $imageService->store($preparedImages);
        $insertParams = [
            ':suggestion_id'=>$suggestionId,
            ':sender_user_id'=>$senderUserId > 0 ? $senderUserId : null,
            ':sender_name'=>$senderName,
            ':sender_email'=>filter_var($senderEmail, FILTER_VALIDATE_EMAIL) ? $senderEmail : null,
            ':recipient_email'=>$recipient,
            ':subject'=>$subject,
            ':body_text'=>$message,
        ];
        $insertSql = 'INSERT INTO improvement_suggestion_replies
            (suggestion_id,sender_user_id,sender_name,sender_email,recipient_email,subject,body_text,status,error_message,sent_at,created_at,updated_at)
            VALUES (:suggestion_id,:sender_user_id,:sender_name,:sender_email,:recipient_email,:subject,:body_text,"pending",NULL,NULL,NOW(),NOW())';
        if ($images) {
            $insertSql = str_replace('body_text,status', 'body_text,attachments_json,status', $insertSql);
            $insertSql = str_replace(':body_text,', ':body_text,:attachments_json,', $insertSql);
            $insertParams[':attachments_json'] = json_encode($images, JSON_THROW_ON_ERROR);
        }
        if (method_exists($pdo, 'withoutAudit')) {
            $pdo->withoutAudit(function ($plainPdo) use ($insertSql, $insertParams, &$replyId): void {
                $insert = $plainPdo->prepare($insertSql);
                $insert->execute($insertParams);
                $replyId = (int)$plainPdo->lastInsertId();
            });
        } else {
            $insert = $pdo->prepare($insertSql);
            $insert->execute($insertParams);
            $replyId = (int)$pdo->lastInsertId();
        }
        if ($replyId <= 0) { throw new RuntimeException('Der Antwortversuch konnte nicht protokolliert werden.'); }

        $submitterName = trim((string)($suggestion['user_name'] ?? ''));
        $originalSubject = trim((string)($suggestion['subject'] ?? ''));
        $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
            .($submitterName !== '' ? '<p>Hallo '.e($submitterName).',</p>' : '')
            .'<div style="white-space:pre-wrap">'.nl2br(e($message)).'</div>'
            .'<p style="margin-top:24px;color:#667085"><strong>Ihre Meldung:</strong> #'.$suggestionId
            .($originalSubject !== '' ? ' · '.e($originalSubject) : '').'</p>'
            .'<p style="color:#667085">Freundliche Grüße<br>'.e($senderName).'<br>Wenzel WeConnect Systemadministration</p>'
            .'</div>';
        $fromEmail = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
            ? $senderEmail
            : trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_reply_to', $fromEmail));
        $bcc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc', ''));
        $attachments = $imageService->mailAttachments($images);
        if (!MailDeliveryService::attachments($recipient, $subject, $mailBody, $fromEmail, $fromName, $replyTo, $attachments, '', $bcc, true, null, $transport)) {
            throw new RuntimeException('Der konfigurierte Mailversand hat die Antwort nicht angenommen.');
        }

        $pdo->prepare('UPDATE improvement_suggestion_replies SET status="sent",error_message=NULL,sent_at=NOW(),updated_at=NOW() WHERE id=:id')
            ->execute([':id'=>$replyId]);
        $sent = true;
    } catch (Throwable $replyError) {
        $error = mb_substr($replyError->getMessage(), 0, 4000, 'UTF-8');
        if ($replyId > 0) {
            try {
                $pdo->prepare('UPDATE improvement_suggestion_replies SET status="failed",error_message=:error,sent_at=NULL,updated_at=NOW() WHERE id=:id')
                    ->execute([':error'=>$error, ':id'=>$replyId]);
            } catch (Throwable) {}
        }
        if ($replyId === 0) { $imageService->remove($images); }
        error_log('Improvement suggestion reply failed for #'.$suggestionId.': '.$error);
    }

    Audit::log(
        $sent ? 'improvement_suggestion.reply_sent' : 'improvement_suggestion.reply_failed',
        current_user_id(),
        'improvement_suggestion',
        (string)$suggestionId,
        ['reply_id'=>$replyId ?: null, 'recipient'=>$recipient, 'subject'=>$subject, 'error'=>$error]
    );
    return ['sent'=>$sent, 'reply_id'=>$replyId, 'recipient'=>$recipient, 'error'=>$error];
}

}
