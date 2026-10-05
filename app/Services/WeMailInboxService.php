<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;

final class WeMailInboxService
{
    public static function surfaceData(PDO $pdo, int $userId, array $query, array $selection, array $folders, array $rows, array $existing, int $connectionId, int $mailboxId, string $folderId, string $folderName, ?array $mailbox, string $q, bool $onlyAttachments, string $error, array $pagination, bool $hasNextPage): array
    {

        $selectedMessageId = trim((string)($query['message_id'] ?? ''));
        $selectedMessage = null;
        foreach ($rows as $row) {
            if ($selectedMessageId !== '' && (string)($row['id'] ?? '') === $selectedMessageId) {
                $selectedMessage = $row;
                break;
            }
        }
        if (!$selectedMessage && $rows) {
            $selectedMessage = $rows[0];
            $selectedMessageId = (string)($selectedMessage['id'] ?? '');
        }
        $messageLoadError = '';
        $resultMailAvailable = false;
        $messageAttachments = [];
        $inlineImages = [];
        $inlineImageLoadError = '';
        $attachmentLoadError = '';
        $access = '';
        if ($selectedMessage && $selectedMessageId !== '' && $mailbox) {
            try {
                $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, (int)($userId ?: 0), $connectionId);
            } catch (Throwable $exception) {
                $messageLoadError = $exception->getMessage();
            }
            if ($access !== '') {
                $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments,isRead,isDraft,sentDateTime,parentFolderId,changeKey';
                $requests = [
                    'message' => \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'?%24select='.\rawurlencode($select),
                    // hasAttachments ist bei reinen Inline-Bildern laut Graph nicht zuverlässig wahr; daher immer parallel abfragen.
                    'attachments' => \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'/attachments?%24top=50&%24select='.\rawurlencode('id,name,contentType,size,isInline'),
                ];
                $results = \App\Services\GraphClient::multiGet($requests, $access);
                if (isset($results['message'])) {
                    if ($results['message']['ok'] && !empty($results['message']['data']['id'])) {
                        $selectedMessage = array_replace($selectedMessage, $results['message']['data']);
                    } elseif (!$results['message']['ok']) {
                        $messageLoadError = (string)($results['message']['error'] ?? '');
                    }
                }
                if(!empty($results['message']['ok']) && \App\Tenancy\TenantTenderMode::enabled() && \App\Auth\Auth::can('tenders.edit') && !\App\Auth\Auth::isViewAsActive() && !\App\Auth\Auth::isImpersonating()) {
                    try { WeMailTenderSource::assertMessage($selectedMessage); $resultMailAvailable = true; } catch(\DomainException) {}
                }
                if (isset($results['attachments'])) {
                    $messageBody = is_array($selectedMessage['body'] ?? null) ? (string)($selectedMessage['body']['content'] ?? '') : '';
                    $bodyCidKeys = \App\Services\WeMailInlineImageService::inlineImageCidKeys($messageBody);
                    if ($results['attachments']['ok']) {
                        $inlineCandidates = [];
                        foreach ((array)($results['attachments']['data']['value'] ?? []) as $attachment) {
                            if (!is_array($attachment) || empty($attachment['id'])) { continue; }
                            $mime = strtolower(trim((string)($attachment['contentType'] ?? '')));
                            $name = strtolower(trim((string)($attachment['name'] ?? '')));
                            $imageCandidate = str_starts_with($mime, 'image/') || preg_match('/\.(png|jpe?g|gif|webp|bmp)$/iu', $name) === 1;
                            if (!empty($attachment['isInline']) || ($bodyCidKeys && $imageCandidate)) {
                                $inlineCandidates[] = $attachment;
                            } else {
                                $messageAttachments[] = $attachment;
                            }
                        }
                        if ($inlineCandidates) {
                            $inlineRequests = [];
                            foreach ($inlineCandidates as $index => $attachment) {
                                $inlineRequests['inline_'.$index] = \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'/attachments/'.\rawurlencode((string)$attachment['id']);
                            }
                            $inlineResults = \App\Services\GraphClient::multiGet($inlineRequests, $access);
                            $inlineTotal = 0;
                            foreach ($inlineCandidates as $index => $attachment) {
                                $result = $inlineResults['inline_'.$index] ?? null;
                                if (!is_array($result) || empty($result['ok']) || !is_array($result['data'] ?? null)) {
                                    $inlineImageLoadError = (string)($result['error'] ?? 'Ein eingebettetes Bild konnte nicht geladen werden.');
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $full = array_replace($attachment, $result['data']);
                                $mime = strtolower(trim((string)($full['contentType'] ?? '')));
                                $mime = ['image/jpg'=>'image/jpeg', 'image/pjpeg'=>'image/jpeg', 'image/x-png'=>'image/png'][$mime] ?? $mime;
                                if ($mime === '' || $mime === 'application/octet-stream') {
                                    $extension = strtolower((string)pathinfo((string)($full['name'] ?? ''), PATHINFO_EXTENSION));
                                    $mime = ['png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'gif'=>'image/gif', 'webp'=>'image/webp', 'bmp'=>'image/bmp'][$extension] ?? $mime;
                                }
                                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) {
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
                                if ($binary === false || $binary === '' || strlen($binary) > 5 * 1024 * 1024 || $inlineTotal + strlen($binary) > 15 * 1024 * 1024) {
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $inlineTotal += strlen($binary);
                                $dataUrl = 'data:'.$mime.';base64,'.base64_encode($binary);
                                $matched = false;
                                foreach ([$full['contentId'] ?? '', $full['name'] ?? ''] as $reference) {
                                    $key = \App\Services\WeMailInlineImageService::inlineImageReferenceKey((string)$reference);
                                    if ($key === '') { continue; }
                                    foreach ($bodyCidKeys as $bodyCidKey => $_) {
                                        $bodyCidFilename = explode('@', $bodyCidKey, 2)[0];
                                        if ($key === $bodyCidKey || $key === $bodyCidFilename) {
                                            $inlineImages[$bodyCidKey] = $dataUrl;
                                            $matched = true;
                                        }
                                    }
                                }
                                if (!$matched) {
                                    if (empty($attachment['isInline'])) {
                                        $messageAttachments[] = $attachment;
                                    } else {
                                        $inlineImageLoadError = 'Ein eingebettetes Bild konnte keiner Content-ID im Mailinhalt zugeordnet werden.';
                                    }
                                }
                            }
                        }
                    } else {
                        $attachmentLoadError = (string)($results['attachments']['error'] ?? '');
                        if ($bodyCidKeys) { $inlineImageLoadError = $attachmentLoadError; }
                    }
                }
            }
        }
        $mailboxChoices = WeMailMailboxNavigation::choices($selection);
        $baseQuery = ['connection_id'=>$connectionId ?: null, 'mailbox_id'=>$mailboxId ?: null];
        $mailboxAddress = trim((string)($mailbox['mailbox_address'] ?? '')) ?: 'Kein Postfach verbunden';
        $visibleFolderName = trim((string)(preg_replace('~^Posteingang\s*/\s*~iu', '', $folderName) ?? $folderName));
        if ($visibleFolderName === '') { $visibleFolderName = 'Posteingang'; }

        $senderAvatars = [];
        foreach ($rows as $row) {
            $sender = GraphMailMessageService::addressParts(is_array($row['from'] ?? null) ? $row['from'] : null);
            $senderAvatars[(string)($sender['email'] ?? '')] = WeMailCustomerService::senderAvatarContext($pdo, (string)($sender['email'] ?? ''));
        }
        $data = get_defined_vars();
        unset($data['pdo'], $data['access']);
        return $data;
    }
}
