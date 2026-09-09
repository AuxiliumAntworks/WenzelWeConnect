<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;

final class OfferMailCopyService
{
    public static function send(PDO $pdo, int $offerId, array $user, MailMessage $message, ?array $sender, ?MailTransport $transport = null): void
    {
        if (OfferSettingStore::get($pdo, 'offer_mail_user_copy_enabled', '1') !== '1' || !filter_var((string)($user['email'] ?? ''), FILTER_VALIDATE_EMAIL)) { return; }
        if (!UserNotificationPreferenceService::enabled($pdo,(int)($user['id']??0),'offer_mail_copy')) { return; }
        $subject = OfferSettingStore::get($pdo, 'offer_mail_user_copy_subject_prefix', 'Kundenmail: ').$message->subject;
        $copy = new MailMessage((string)$user['email'], $subject, $message->body, $message->fromEmail, $message->fromName, $message->replyTo, '', '', $message->html, $message->attachments, $message->format);
        $status = 'failed'; $error = '';
        try {
            $ok = $copy->format === 'pdf'
                ? MailDeliveryService::pdf($copy->to, $subject, $copy->body, $copy->fromEmail, $copy->fromName, $copy->replyTo, $copy->attachments[0]['name'], $copy->attachments[0]['content'], '', '', $copy->html, $sender, $transport)
                : MailDeliveryService::text($copy->to, $subject, $copy->body, $copy->fromEmail, $copy->fromName, $copy->replyTo, '', '', $copy->html, $sender, $transport);
            if (!$ok) { throw new RuntimeException('User-Kopie konnte nicht übergeben werden.'); }
            $status = 'sent';
        } catch (Throwable $exception) { $error = $exception->getMessage(); }
        OfferMailLogService::record($pdo, $offerId, (int)($user['id'] ?? 0) ?: null, [
            'to_email'=>$copy->to, 'subject'=>$subject, 'body'=>$copy->body, 'reply_to_email'=>$copy->replyTo,
            'attachment_filename'=>$copy->attachments[0]['name'] ?? '', 'status'=>$status, 'error_message'=>$error, 'from_email'=>$copy->fromEmail,
        ], $sender);
    }
}
