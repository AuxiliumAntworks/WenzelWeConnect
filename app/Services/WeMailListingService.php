<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;

final class WeMailListingService
{
    public static function pageData(PDO $pdo, int $currentUserId, array $selection, string $q, bool $onlyAttachments, array $pagination, bool $isWeMail, bool $targetOffer, bool $refresh): array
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
        $hasNextPage = false;
        $folderTotal = null;

        try {
            if (!$mailbox) {
                throw new RuntimeException('Noch kein lesbares Microsoft-Postfach eingerichtet.');
            }
            $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, $currentUserId, $connectionId);
            $folders = \App\Services\M365FolderService::folders($pdo, $currentUserId, $mailbox, $refresh);
        if ($isWeMail) {
                $hiddenFolderNames = ['synchronisierungsprobleme', 'sync issues'];
                $folders = array_values(array_filter($folders, static function (array $folder) use ($hiddenFolderNames): bool {
                    $name = mb_strtolower(trim((string)($folder['displayName'] ?? '')), 'UTF-8');
                    $pathSegments = preg_split('~\s*/\s*~u', $name) ?: [$name];
                    $rootName = trim((string)($pathSegments[0] ?? ''));
                    return !in_array($rootName, $hiddenFolderNames, true);
                }));
            }
            $folderValid = false;
            foreach ($folders as $folder) {
                if ((string)$folder['id'] === $folderId) {
                    $folderValid = true;
                    $folderName = (string)($folder['displayName'] ?? $folderName);
                    $folderTotal = isset($folder['totalItemCount']) ? max(0, (int)$folder['totalItemCount']) : null;
                    break;
                }
            }
            if (!$folderValid && $folders) {
                $folderId = (string)$folders[0]['id'];
                $folderName = (string)($folders[0]['displayName'] ?? 'Posteingang');
                $folderTotal = isset($folders[0]['totalItemCount']) ? max(0, (int)$folders[0]['totalItemCount']) : null;
            }
            $connected = true;
            if ($q === '' && !$onlyAttachments && $folderTotal !== null) {
                $pagination['total'] = $folderTotal;
                $pagination['pages'] = max(1, (int)ceil($folderTotal / (int)$pagination['per_page']));
                if ((int)$pagination['page'] > (int)$pagination['pages']) {
                    $pagination['page'] = (int)$pagination['pages'];
                    $pagination['offset'] = ((int)$pagination['page'] - 1) * (int)$pagination['per_page'];
                }
            }
            $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,receivedDateTime,bodyPreview,hasAttachments,isRead';
            $base = \App\Services\M365MailboxService::graphBase($mailbox);
            $top = (int)$pagination['per_page'] + 1;
            $skip = (int)$pagination['offset'];
            if ($q !== '') {
                $safe = str_replace('"', '', $q);
                $url = $base.'/messages?%24search='.\rawurlencode('"'.$safe.'"').'&%24top='.$top.'&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            } else {
                $url = $base.'/mailFolders/'.\rawurlencode($folderId).'/messages?%24top='.$top.'&%24orderby=receivedDateTime%20desc&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            }
            $result = \App\Services\GraphClient::request('GET', $url, $access);
            foreach (($result['value'] ?? []) as $message) {
                if ($onlyAttachments && empty($message['hasAttachments'])) {
                    continue;
                }
                $rows[] = $message;
            }
            if (isset($pagination['total'], $pagination['pages'])) {
                $hasNextPage = (int)$pagination['page'] < (int)$pagination['pages'];
                if (count($rows) > (int)$pagination['per_page']) {
                    $rows = array_slice($rows, 0, (int)$pagination['per_page']);
                }
            } elseif (count($rows) > (int)$pagination['per_page']) {
                $hasNextPage = true;
                $rows = array_slice($rows, 0, (int)$pagination['per_page']);
            } elseif (!empty($result['@odata.nextLink'])) {
                $hasNextPage = true;
            }
            \App\Services\M365SelectionService::saveLast($pdo, $currentUserId, $connectionId, $mailboxId, $folderId, $folderName);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $selection['folder_id'] = $folderId;
        $existing = $targetOffer ? [] : \App\Services\WeMailCustomerService::existingLeadMap($pdo, $rows, $currentUserId, $mailboxId, $mailbox);

            return compact('rows','error','connected','folders','folderName','hasNextPage','folderTotal','selection','folderId','pagination','existing');
    }
}
