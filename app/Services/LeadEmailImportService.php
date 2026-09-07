<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadEmailImportService
{
    public function handle(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        wenzel_lead_email_import_schema_ensure($pdo);
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $userId = (int) current_user_id();
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        try {
            $lead = $leadId > 0 ? wenzel_lead_full($pdo, $leadId) : null;
        } catch (Throwable $exception) {
            $lead = null;
        }
        if (!$lead) {
            http_response_code(404);
            exit('Lead nicht gefunden.');
        }

        $connectionId = (int) ($_GET['connection_id'] ?? $_POST['connection_id'] ?? 0);
        $mailboxId = (int) ($_GET['mailbox_id'] ?? $_POST['mailbox_id'] ?? 0);
        $folderId = trim((string) ($_GET['folder_id'] ?? $_POST['folder_id'] ?? ''));
        $selection = \App\Services\M365SelectionService::selection($pdo, $userId, $connectionId, $mailboxId, $folderId);
        $connectionId = (int) $selection['connection_id'];
        $mailboxId = (int) $selection['mailbox_id'];
        $folderId = (string) $selection['folder_id'];
        $mailbox = $selection['mailbox'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $messageId = trim((string) ($_POST['message_id'] ?? ''));
            $importMode = 'eml';
            if ($messageId === '') {
                redirect('/admin/leads/email-import?id='.$leadId.'&error='.urlencode('Keine E-Mail ausgewählt.'));
            }
            try {
                $result = wenzel_lead_import_outlook_message($pdo, $leadId, $messageId, false, $connectionId, $mailboxId, $folderId, $importMode);
                $url = '/admin/leads/show?id='.$leadId.'&email_imported=1&eml='.(int) ($result['eml'] ?? 0).'&import_mode='.rawurlencode($importMode);
                if (!empty($result['errors'])) {
                    $url .= '&email_import_warning='.urlencode(implode(' | ', $result['errors']));
                }
                redirect($url.'#lead-documents');
            } catch (Throwable $exception) {
                redirect('/admin/leads/email-import?id='.$leadId.'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.rawurlencode($folderId).'&error='.urlencode($exception->getMessage()));
            }
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        $onlyAttachments = !empty($_GET['has_attachments']);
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
        require dirname(__DIR__).'/Views/leads/email-import.php';
    }
}
