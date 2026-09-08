<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;

final class LeadEmailImportService
{
    public static function pageData(PDO $pdo, int $userId, int $leadId, array $selection, string $query, bool $onlyAttachments): array
    {
        $connectionId = (int)$selection['connection_id'];
        $mailboxId = (int)$selection['mailbox_id'];
        $folderId = (string)$selection['folder_id'];
        $mailbox = $selection['mailbox'];
        $rows = [];
        $error = '';
        $connected = false;
        $folders = [];
        $folderName = 'Posteingang';
        try {
            if (!$mailbox) {
                throw new RuntimeException('Noch kein lesbares Microsoft-Postfach eingerichtet.');
            }
            $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, $userId, $connectionId);
            $folders = \App\Services\M365FolderService::folders($pdo, $userId, $mailbox);
            $folderValid = false;
            foreach ($folders as $folder) {
                if ((string) $folder['id'] === $folderId) {
                    $folderValid = true;
                    $folderName = (string) ($folder['displayName'] ?? $folderName);
                    break;
                }
            }
            if (!$folderValid && $folders) {
                $folderId = (string) $folders[0]['id'];
                $folderName = (string) ($folders[0]['displayName'] ?? 'Posteingang');
            }
            $connected = true;
            $select = 'id,subject,from,toRecipients,receivedDateTime,bodyPreview,hasAttachments,internetMessageId,conversationId';
            $base = \App\Services\M365MailboxService::graphBase($mailbox);
            if ($query !== '') {
                $safe = str_replace('"', '', $query);
                $url = $base.'/messages?%24search='.rawurlencode('"'.$safe.'"').'&%24top=25&%24select='.rawurlencode($select);
            } else {
                $url = $base.'/mailFolders/'.rawurlencode($folderId).'/messages?%24top=25&%24orderby=receivedDateTime%20desc&%24select='.rawurlencode($select);
            }
            $response = \App\Services\GraphClient::request('GET', $url, $access);
            foreach ($response['value'] ?? [] as $message) {
                if ($onlyAttachments && empty($message['hasAttachments'])) {
                    continue;
                }
                $rows[] = $message;
            }
            \App\Services\M365SelectionService::saveLast($pdo, $userId, $connectionId, $mailboxId, $folderId, $folderName);
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
        $selection['folder_id'] = $folderId;
        return compact('rows', 'error', 'connected', 'folders', 'folderName', 'folderId', 'selection');
    }
}
