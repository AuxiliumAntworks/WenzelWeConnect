<?php
declare(strict_types=1);

namespace App\Http\Controller;
use App\Services\LeadEmailImportService;

use App\Auth\Auth;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadEmailImportController
{
    public function show(): void { $this->handle(); }
    public function import(): void { $this->handle(); }

    private function handle(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        \App\Services\LeadMailImportSchemaService::ensure($pdo);
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $userId = (int) current_user_id();
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        try {
            $lead = $leadId > 0 ? \App\Services\LeadDataService::find($pdo, $leadId) : null;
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
                redirect('/system/leads/email-import?id='.$leadId.'&error='.urlencode('Keine E-Mail ausgewählt.'));
            }
            try {
                $result = \App\Services\LeadMailImportService::import(\current_user_id(), $pdo, $leadId, $messageId, false, $connectionId, $mailboxId, $folderId, $importMode);
                $url = '/system/leads/show?id='.$leadId.'&email_imported=1&eml='.(int) ($result['eml'] ?? 0).'&import_mode='.rawurlencode($importMode);
                if (!empty($result['errors'])) {
                    $url .= '&email_import_warning='.urlencode(implode(' | ', $result['errors']));
                }
                redirect($url.'#lead-documents');
            } catch (Throwable $exception) {
                redirect('/system/leads/email-import?id='.$leadId.'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.rawurlencode($folderId).'&error='.urlencode($exception->getMessage()));
            }
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        $onlyAttachments = !empty($_GET['has_attachments']);
        $data = LeadEmailImportService::pageData($pdo, $userId, $leadId, $selection, $query, $onlyAttachments);
        extract($data, EXTR_OVERWRITE);
        require dirname(__DIR__, 2).'/Views/leads/email-import.php';
    }
}
