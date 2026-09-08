<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class WeMailMessageActionService
{
    public static function move(array $context, array $mailbox, string $messageId, string $destinationId): void
    {
            $folders = \App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox);
            $allowed = false;
            foreach ($folders as $folder) {
                if ((string)($folder['id'] ?? '') === $destinationId) { $allowed = true; break; }
            }
            if (!$allowed) { throw new RuntimeException('Der Zielordner ist nicht verfügbar.'); }
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/move', $access, ['destinationId'=>$destinationId]);
            Audit::log('wemail.message.moved', (int)$context['user_id'], 'mail', $messageId, ['destination_folder_id'=>$destinationId, 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
    }

    public static function delete(array $context, array $mailbox, string $messageId): void
    {
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            \App\Services\GraphClient::request('DELETE', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId), $access);
            Audit::log('wemail.message.deleted', (int)$context['user_id'], 'mail', $messageId, ['mailbox_id'=>(int)$context['selection']['mailbox_id']]);
    }
    public static function ensureDoneFolder(array $context, array $mailbox): array
    {
        $folderName = '» ERLEDIGT';
            $folders = \App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox);
            $folder = null;
            foreach ($folders as $candidate) {
                $candidateName = trim((string)($candidate['displayName'] ?? ''));
                if (!str_contains($candidateName, '/') && mb_strtolower($candidateName, 'UTF-8') === mb_strtolower($folderName, 'UTF-8')) {
                    $folder = $candidate;
                    break;
                }
            }

            $created = false;
            if (!$folder) {
                $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
                try {
                    $folder = \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::graphBase($mailbox).'/mailFolders', $access, ['displayName'=>$folderName]);
                    $created = true;
                    \App\Services\M365FolderService::invalidateCache((int)$context['selection']['mailbox_id']);
                    Audit::log('wemail.folder.created', (int)$context['user_id'], 'mail_folder', (string)($folder['id'] ?? ''), ['display_name'=>$folderName, 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
                } catch (Throwable $createException) {
                    // Ein paralleles WeMail-Fenster kann den Ordner unmittelbar zuvor angelegt haben.
                    foreach (\App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox, true) as $candidate) {
                        $candidateName = trim((string)($candidate['displayName'] ?? ''));
                        if (!str_contains($candidateName, '/') && mb_strtolower($candidateName, 'UTF-8') === mb_strtolower($folderName, 'UTF-8')) {
                            $folder = $candidate;
                            break;
                        }
                    }
                    if (!$folder) { throw $createException; }
                }
            }

            $folderId = trim((string)($folder['id'] ?? ''));
            if ($folderId === '') {
                throw new RuntimeException('Der Ordner wurde von Microsoft nicht bestätigt.');
            }
        return ['ok'=>true, 'folder'=>['id'=>$folderId, 'displayName'=>$folderName], 'created'=>$created];
    }
}
