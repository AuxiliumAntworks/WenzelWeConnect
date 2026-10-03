<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class WeMailComposeService
{
    public static function send(array $context, array $mailbox, string $messageId, string $action, string $access, string $signatureHtml, string $toValue, string $ccValue, string $bccValue, string $subjectValue, string $bodyValue, array $attachments): string
    {
            $draftId = '';
            $sendAttempted = false;
            try {
                $to = \App\Services\WeMailRecipientService::composeRecipientList($toValue, 'An');
                $cc = \App\Services\WeMailRecipientService::composeRecipientList($ccValue, 'CC');
                $bcc = \App\Services\WeMailRecipientService::composeRecipientList($bccValue, 'BCC');
                if (!$to) { throw new RuntimeException('Mindestens ein Empfänger ist erforderlich.'); }
                $subjectValue = trim($subjectValue);
                if ($subjectValue === '') { throw new RuntimeException('Betreff fehlt.'); }
                $bodyValue = trim((string)\App\Services\MailEditorService::html($bodyValue));
                if (stripos($bodyValue, 'w-user-mail-signature') === false && $signatureHtml !== '') {
                    $marker = stripos($bodyValue, '<div class="wemail-original-message"');
                    $bodyValue = $marker === false ? $bodyValue.$signatureHtml : substr($bodyValue, 0, $marker).$signatureHtml.substr($bodyValue, $marker);
                }
                [$bodyValue, $inlineAttachments] = \App\Services\MailMimeBuilder::extractInlineImages($bodyValue);
                if (trim(strip_tags($bodyValue)) === '') { throw new RuntimeException('Nachrichtentext fehlt.'); }


                $createAction = ['reply'=>'createReply', 'reply_all'=>'createReplyAll', 'forward'=>'createForward'][$action];
                $draft = \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/'.$createAction, $access);
                $draftId = trim((string)($draft['id'] ?? ''));
                if ($draftId === '') { throw new RuntimeException('Microsoft hat keinen Mailentwurf zurückgegeben.'); }
                $draftUrl = \App\Services\M365MailboxService::messageUrl($mailbox, $draftId);
                \App\Services\GraphClient::request('PATCH', $draftUrl, $access, [
                    'subject'=>$subjectValue,
                    'body'=>['contentType'=>'HTML', 'content'=>$bodyValue],
                    'toRecipients'=>\App\Services\WeMailRecipientService::graphRecipientPayload($to),
                    'ccRecipients'=>\App\Services\WeMailRecipientService::graphRecipientPayload($cc),
                    'bccRecipients'=>\App\Services\WeMailRecipientService::graphRecipientPayload($bcc),
                ]);
                foreach ($attachments as $attachment) {
                    \App\Services\GraphClient::request('POST', $draftUrl.'/attachments', $access, [
                        '@odata.type'=>'#microsoft.graph.fileAttachment', 'name'=>$attachment['name'], 'contentType'=>$attachment['mime'], 'contentBytes'=>base64_encode($attachment['content']),
                    ]);
                }
                foreach ($inlineAttachments as $attachment) {
                    \App\Services\GraphClient::request('POST', $draftUrl.'/attachments', $access, [
                        '@odata.type'=>'#microsoft.graph.fileAttachment', 'name'=>$attachment['name'], 'contentType'=>$attachment['mime'], 'contentBytes'=>base64_encode($attachment['content']), 'isInline'=>true, 'contentId'=>$attachment['content_id'],
                    ]);
                }
                // Read the prepared draft, including attachments inherited by forwards/replies.
                $snapshot = GraphClient::request('GET', $draftUrl.'?$expand=attachments', $access);
                if (!isset($snapshot['body']['content'], $snapshot['toRecipients'], $snapshot['subject'])) {
                    throw new RuntimeException('Der vollständige Mailentwurf konnte nicht für das Mail-Log gelesen werden.');
                }
                $next = $snapshot['attachments@odata.nextLink'] ?? null;
                while (is_string($next) && $next !== '') {
                    $page = GraphClient::request('GET', $next, $access);
                    $snapshot['attachments'] = array_merge($snapshot['attachments'] ?? [], $page['value'] ?? []);
                    $next = $page['@odata.nextLink'] ?? null;
                }
                (new MailLogService())->sendGraph($snapshot, (string)$mailbox['mailbox_address'], static function (?array $prepared = null) use ($draftUrl, $access, $snapshot, &$sendAttempted): bool {
                    $prepared ??= $snapshot;
                    if ($prepared['body'] !== $snapshot['body']) {
                        GraphClient::request('PATCH', $draftUrl, $access, ['body'=>$prepared['body']]);
                    }
                    $sendAttempted = true;
                    GraphClient::request('POST', $draftUrl.'/send', $access);
                    return true;
                }, actorId: (int)$context['user_id']);
                Audit::log('wemail.message.'.$action.'.sent', (int)$context['user_id'], 'mail', $messageId, ['to'=>$to, 'cc'=>$cc, 'bcc_count'=>count($bcc), 'attachments'=>array_column($attachments, 'name'), 'inline_images'=>count($inlineAttachments), 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
                $notice = ['reply'=>'Antwort gesendet.', 'reply_all'=>'Antwort an alle gesendet.', 'forward'=>'Nachricht weitergeleitet.'][$action];
                return $notice;
            } catch (Throwable $exception) {
                if ($draftId !== '' && !$sendAttempted) {
                    try { \App\Services\GraphClient::request('DELETE', \App\Services\M365MailboxService::messageUrl($mailbox, $draftId), $access); } catch (Throwable) {}
                }
                Audit::log('wemail.message.'.$action.'.failed', (int)$context['user_id'], 'mail', $messageId, ['error'=>$exception->getMessage(), 'draft_id'=>$draftId]);
                throw new RuntimeException($exception->getMessage().($sendAttempted ? ' Der Outlook-Entwurf bleibt zur Kontrolle im Postfach erhalten.' : ''), 0, $exception);
            }
    }
    public static function defaults(array $message, array $mailbox, array $currentUser, string $action): array
    {
        $ownEmails = [];
        foreach ([(string)($mailbox['mailbox_address'] ?? ''), (string)($currentUser['email'] ?? '')] as $ownEmail) {
            $ownEmail = strtolower(trim($ownEmail));
            if (filter_var($ownEmail, FILTER_VALIDATE_EMAIL)) { $ownEmails[$ownEmail] = true; }
        }
        $from = \App\Services\WeMailRecipientService::graphRecipientEmails($message['replyTo'] ?? []);
        if (!$from) { $from = \App\Services\WeMailRecipientService::graphRecipientEmails(isset($message['from']) ? [$message['from']] : []); }
        $originalTo = \App\Services\WeMailRecipientService::graphRecipientEmails($message['toRecipients'] ?? []);
        $originalCc = \App\Services\WeMailRecipientService::graphRecipientEmails($message['ccRecipients'] ?? []);
        $notOwn = static fn(string $email): bool => !isset($ownEmails[strtolower($email)]);
        $replyTarget = array_values(array_filter($from, $notOwn));
        if (!$replyTarget) { $replyTarget = array_values(array_filter($originalTo, $notOwn)); }

        $toDefault = [];
        $ccDefault = [];
        if ($action === 'reply') {
            $toDefault = $replyTarget ? [$replyTarget[0]] : [];
        } elseif ($action === 'reply_all') {
            $toDefault = \App\Services\WeMailRecipientService::uniqueEmails(array_merge($replyTarget, array_values(array_filter($originalTo, $notOwn))));
            $toLower = array_map('strtolower', $toDefault);
            $ccDefault = \App\Services\WeMailRecipientService::uniqueEmails(array_values(array_filter($originalCc, static fn(string $email): bool => $notOwn($email) && !in_array(strtolower($email), $toLower, true))));
        }

        $subjectOriginal = trim((string)($message['subject'] ?? ''));
        $subjectDefault = $action === 'forward'
            ? (preg_match('/^(WG|FW|FWD):/iu', $subjectOriginal) ? $subjectOriginal : 'WG: '.$subjectOriginal)
            : (preg_match('/^(AW|RE):/iu', $subjectOriginal) ? $subjectOriginal : 'AW: '.$subjectOriginal);
        return compact('toDefault','ccDefault','subjectDefault','subjectOriginal');
    }
}
