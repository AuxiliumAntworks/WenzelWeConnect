<?php
declare(strict_types=1);

namespace App\Services;

final class MailDeliveryService
{
    /** Tenant-scoped entry point. Caller authorizes business action and recipient access. */
    public static function forTenant(\PDO $pdo, int $tenantId, MailMessage $message): bool
    {
        return \App\Tenancy\TenantMailDelivery::send($pdo, $tenantId, $message);
    }

    public static function text(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null, ?MailTransport $transportAdapter = null): bool
    {
        [$body, $html] = SystemMailTemplateService::prepare($subject, $body, $html);
        $attachments = [];
        $message = new MailMessage($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, $html, $attachments, 'text');
        return ($transportAdapter ?? MailTransportFactory::create((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail'), $m365Sender))->send($message);
    }

    public static function pdf(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null, ?MailTransport $transportAdapter = null): bool
    {
        [$body, $html] = SystemMailTemplateService::prepare($subject, $body, $html);
        $attachments = [['name'=>$filename, 'mime'=>'application/pdf', 'content'=>$pdfBinary]];
        $message = new MailMessage($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, $html, $attachments, 'pdf');
        return ($transportAdapter ?? MailTransportFactory::create((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail'), $m365Sender))->send($message);
    }

    public static function attachments(string $to,string $subject,string $body,string $fromEmail,string $fromName,string $replyTo,array $attachments,string $cc='',string $bcc='',bool $html=true,?array $m365Sender=null, ?MailTransport $transportAdapter = null): bool
    {
        $sanitizeHeader = [MailHeaderSanitizer::class, 'sanitize'];
        $to=$sanitizeHeader($to);$subject=$sanitizeHeader($subject);$fromEmail=$sanitizeHeader($fromEmail);$fromName=$sanitizeHeader($fromName);$replyTo=$sanitizeHeader($replyTo);$cc=$sanitizeHeader($cc);$bcc=$sanitizeHeader($bcc);
        [$body, $html] = SystemMailTemplateService::prepare($subject, $body, $html);
        if ($html) { [$body, $inlineAttachments] = MailMimeBuilder::extractInlineImages($body); $attachments = array_merge($attachments, $inlineAttachments); }
        $message = new MailMessage($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, $html, $attachments, 'attachments');
        return ($transportAdapter ?? MailTransportFactory::create((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail'), $m365Sender))->send($message);
    }
}
