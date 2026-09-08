<?php
declare(strict_types=1);
namespace App\Views;

final class WeMailComposeRenderer
{
    public static function quote(array $message, string $action, string $subjectOriginal): string
    {
        $originalBody = is_array($message['body'] ?? null) ? $message['body'] : [];
        $originalContent = (string)($originalBody['content'] ?? '');
        $originalHtml = strtolower((string)($originalBody['contentType'] ?? '')) === 'html'
            ? \App\Services\LeadContentService::sanitize($originalContent)
            : nl2br(\e($originalContent));
        $sender = \App\Services\WeMailRecipientService::graphRecipientLabel(isset($message['from']) ? $message['from'] : []);
        $sentAt = !empty($message['receivedDateTime']) ? date('d.m.Y H:i', strtotime((string)$message['receivedDateTime'])) : '';
        $originalToLabel = implode(', ', \App\Services\WeMailRecipientService::graphRecipientEmails($message['toRecipients'] ?? []));
        $quoteTitle = $action === 'forward' ? 'Weitergeleitete Nachricht' : 'Ursprüngliche Nachricht';
        $quoteMeta = '<p style="margin:0 0 10px"><strong>'.\e($quoteTitle).'</strong><br><strong>Von:</strong> '.\e($sender).'<br><strong>Gesendet:</strong> '.\e($sentAt)
            .($originalToLabel !== '' ? '<br><strong>An:</strong> '.\e($originalToLabel) : '').'<br><strong>Betreff:</strong> '.\e($subjectOriginal).'</p>';
        $quoteHtml = '<div class="wemail-original-message" style="margin-top:18px;padding-left:14px;border-left:3px solid #d8dee6;color:#4b5563">'.$quoteMeta.$originalHtml.'</div>';

        return $quoteHtml;
    }
}
