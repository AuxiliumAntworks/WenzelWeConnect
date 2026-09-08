<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;

final class WeMailAttachmentService
{
    public static function messageFileAttachments(array $context, string $messageId): array
    {
        $mailbox = $context['selection']['mailbox'];
        if (!$mailbox) { throw new RuntimeException('Das Postfach ist nicht verfügbar.'); }
        $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
        $base = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments';
        $result = \App\Services\GraphClient::request('GET', $base.'?%24top=50', $access);
        $files = [];
        foreach ((array)($result['value'] ?? []) as $attachment) {
            if (!is_array($attachment) || (string)($attachment['@odata.type'] ?? '') !== '#microsoft.graph.fileAttachment' || !empty($attachment['isInline'])) { continue; }
            $attachmentId = (string)($attachment['id'] ?? '');
            if ($attachmentId === '') { continue; }
            $full = $attachment;
            if (empty($full['contentBytes'])) { $full = \App\Services\GraphClient::request('GET', $base.'/'.\rawurlencode($attachmentId), $access); }
            $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
            if ($binary === false || $binary === '') { continue; }
            $files[] = ['name'=>(string)($full['name'] ?? 'Mailanhang'), 'mime'=>(string)($full['contentType'] ?? 'application/octet-stream'), 'binary'=>$binary];
        }
        return $files;
    }

    public static function embedMessageInlineImagesForPreview(array $mailbox, string $messageId, string $html, string $access): string
    {
        $bodyCidKeys = \App\Services\WeMailInlineImageService::inlineImageCidKeys($html);
        if (!$bodyCidKeys) { return $html; }

        try {
            $base = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments';
            $list = \App\Services\GraphClient::request('GET', $base.'?%24top=50&%24select='.\rawurlencode('id,name,contentType,size,isInline'), $access);
            $candidates = [];
            foreach ((array)($list['value'] ?? []) as $attachment) {
                if (!is_array($attachment) || empty($attachment['id'])) { continue; }
                $mime = strtolower(trim((string)($attachment['contentType'] ?? '')));
                $name = strtolower(trim((string)($attachment['name'] ?? '')));
                if (str_starts_with($mime, 'image/') || preg_match('/\.(png|jpe?g|gif|webp|bmp)$/iu', $name) === 1) {
                    $candidates[] = $attachment;
                }
            }
            if (!$candidates) { return $html; }

            $requests = [];
            foreach ($candidates as $index => $attachment) {
                $requests['preview_inline_'.$index] = $base.'/'.\rawurlencode((string)$attachment['id']);
            }
            $results = \App\Services\GraphClient::multiGet($requests, $access);
            $inlineImages = [];
            $inlineTotal = 0;
            foreach ($candidates as $index => $attachment) {
                $result = $results['preview_inline_'.$index] ?? null;
                if (!is_array($result) || empty($result['ok']) || !is_array($result['data'] ?? null)) { continue; }
                $full = array_replace($attachment, $result['data']);
                $mime = strtolower(trim((string)($full['contentType'] ?? '')));
                $mime = ['image/jpg'=>'image/jpeg', 'image/pjpeg'=>'image/jpeg', 'image/x-png'=>'image/png'][$mime] ?? $mime;
                if ($mime === '' || $mime === 'application/octet-stream') {
                    $extension = strtolower((string)pathinfo((string)($full['name'] ?? ''), PATHINFO_EXTENSION));
                    $mime = ['png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'gif'=>'image/gif', 'webp'=>'image/webp', 'bmp'=>'image/bmp'][$extension] ?? $mime;
                }
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) { continue; }
                $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
                if ($binary === false || $binary === '' || strlen($binary) > 5 * 1024 * 1024 || $inlineTotal + strlen($binary) > 15 * 1024 * 1024) { continue; }
                $inlineTotal += strlen($binary);
                $dataUrl = 'data:'.$mime.';base64,'.base64_encode($binary);
                foreach ([$full['contentId'] ?? '', $full['name'] ?? ''] as $reference) {
                    $key = \App\Services\WeMailInlineImageService::inlineImageReferenceKey((string)$reference);
                    if ($key === '') { continue; }
                    foreach ($bodyCidKeys as $bodyCidKey => $_) {
                        $bodyCidFilename = explode('@', $bodyCidKey, 2)[0];
                        if ($key === $bodyCidKey || $key === $bodyCidFilename) { $inlineImages[$bodyCidKey] = $dataUrl; }
                    }
                }
            }
            return \App\Services\WeMailInlineImageService::embedInlineImages($html, $inlineImages);
        } catch (Throwable $exception) {
            error_log('Lead-Mail-Vorschau: Inline-Bilder konnten nicht geladen werden: '.$exception->getMessage());
            return $html;
        }
    }
    public static function download(array $context, array $mailbox, string $messageId, string $attachmentId): array
    {
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            $url = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments/'.\rawurlencode($attachmentId);
            $attachment = \App\Services\GraphClient::request('GET', $url, $access);
            $binary = base64_decode((string)($attachment['contentBytes'] ?? ''), true);
            if ($binary === false || $binary === '') {
                throw new RuntimeException('Der Anhang enthält keine direkt herunterladbaren Dateidaten.');
            }
            $name = trim((string)($attachment['name'] ?? 'Anhang')) ?: 'Anhang';
            $name = str_replace(["\r", "\n", '/', '\\'], '_', $name);
            $mime = trim((string)($attachment['contentType'] ?? 'application/octet-stream')) ?: 'application/octet-stream';
        return compact('name','mime','binary');
    }
}
