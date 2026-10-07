<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Auth\Auth;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadInternalMailService
{
    public function __construct(private readonly ?\Closure $tenantTransportFactory=null) {}

    public function handle(): void
    {
        require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('offers.mail');
        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        if($access){TenantMailTemplateStore::within($pdo,$access->tenant,fn()=>$this->handleForm($pdo));return;}
        $this->handleForm($pdo);
    }

    private function handleForm(\PDO $pdo): void
    {
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }
        $lead = \App\Services\LeadDataService::find($pdo, $leadId);
        $docs = \App\Services\LeadDocumentStorageService::rows($pdo, $leadId);
        $user = Auth::user() ?: [];
        $toDefault = trim((string) ($user['email'] ?? ''));
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $senderOptions = LeadMailSenderService::options($pdo, (int) current_user_id());
        try {$senderSelected = LeadMailSenderService::selection($pdo, (int) current_user_id(), (int) ($_POST['sender_mailbox_id'] ?? 0));}
        catch (\DomainException) {$senderSelected=null;} // The existing POST failure path reports a stale or revoked choice.
        $contactRecipients = \App\Services\LeadMailCustomerService::internalRecipients($pdo, isset($lead['tenant_id']) ? (int)$lead['tenant_id'] : null);
        $contactRecipientMap = [];
        foreach ($contactRecipients as $recipient) {
            $contactRecipientMap[(int) $recipient['id']] = $recipient;
        }
        $subjectTemplate = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'lead_mail_internal_subject', 'Lead intern: {customer.name} · {lead.subject}', TenantMailTemplateStore::forRecord($pdo, $lead));
        $bodyTemplate = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'lead_mail_internal_body', "Hallo,\n\nbitte den folgenden Lead prüfen bzw. bearbeiten.\n\nKunde: {customer.name}\nLead: {lead.subject}\nTyp: {lead.type}\nStatus: {lead.status}\n\nLead im System: {lead.url}\n\nFreundliche Grüße\n{user.name}", TenantMailTemplateStore::forRecord($pdo, $lead));
        $subjectDefault = PhoneClearLineService::replace($subjectTemplate, \App\Services\LeadMailTemplateDataService::values($lead, $user, ''));
        $bodyDefault = \App\Services\MailEditorService::textareaValue($bodyTemplate);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            redirect($this->send($pdo, $leadId, $lead, $docs, $user, $contactRecipientMap));
        }

        require dirname(__DIR__).'/Views/leads/send-internal.php';
    }

    private function send($pdo, int $leadId, array $lead, array $docs, array $user, array $contactRecipientMap): string
    {
        csrf_check();
        $toList = [];
        foreach (array_map('intval', $_POST['recipient_contact_ids'] ?? []) as $contactId) {
            if (isset($contactRecipientMap[$contactId])) {
                $email = trim((string) ($contactRecipientMap[$contactId]['email'] ?? ''));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $toList[mb_strtolower($email, 'UTF-8')] = $email;
                }
            }
        }
        foreach (\App\Services\MailAddressService::parse(trim((string) ($_POST['to_email'] ?? ''))) as $email) {
            $toList[mb_strtolower($email, 'UTF-8')] = $email;
        }
        $to = implode(', ', array_values($toList));
        $cc = trim((string) ($_POST['cc_email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $bodyRaw = (string) ($_POST['body'] ?? '');
        $body = \App\Services\MailBadgeService::withBadge(\App\Services\LeadMailTemplateService::html($bodyRaw, $lead, $user, ''), \App\Services\MailBadgeService::value('lead_mail_internal_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $lead), $pdo));
        $body = MailFooterService::attach($body, 'lead_mail_internal', TenantMailTemplateStore::forRecord($pdo, $lead), $pdo);
        $status = 'failed';
        $error = '';
        $names = [];
        $m365Sender = [];
        $fromEmail = null;
        try {
            if (!$toList) {
                throw new RuntimeException('Mindestens ein gültiger interner Empfänger fehlt.');
            }
            if ($subject === '') {
                throw new RuntimeException('Betreff fehlt.');
            }
            $attachments = [];
            $attachPdf = isset($_POST['attach_pdf']);
            if ($attachPdf) {
                [$pdfName, $pdfBinary] = \App\Services\LeadPdfService::create($pdo, $leadId);
                $attachments[] = ['name' => $pdfName, 'mime' => 'application/pdf', 'content' => $pdfBinary];
                $names[] = $pdfName;
            }
            $selected = array_map('intval', $_POST['document_ids'] ?? []);
            foreach ($docs as $document) {
                if (!in_array((int) $document['id'], $selected, true)) {
                    continue;
                }
                $file = \App\Services\LeadDocumentStorageService::root().'/'.ltrim((string) $document['storage_path'], '/');
                if (is_file($file)) {
                    $attachments[] = ['name' => $document['original_name'], 'mime' => $document['mime_type'], 'content' => file_get_contents($file)];
                    $names[] = $document['original_name'];
                }
            }
            $access=\App\Tenancy\LeadRequestContext::access($pdo);$transport=null;
            if($access){
                [$fromEmail,$fromName,$reply,$m365Sender,$transport]=(new LeadTenantMailTransport($pdo,$access,$leadId,(int)($_POST['sender_mailbox_id']??0),$user,true,$this->tenantTransportFactory))->context();
                $bcc=''; // The adapter supplies only this lead tenant's archive copy.
            }else{
                [$fromEmail, $fromName, $reply, $m365Sender] = \App\Services\M365SenderService::context($pdo, (int) current_user_id(), (int) ($_POST['sender_mailbox_id'] ?? 0), $user);
                $bcc = trim((string) \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_archive_bcc', ''));
            }
            LeadMailWriteScope::authorize($pdo,$leadId);
            if (!\App\Services\MailDeliveryService::attachments($to, $subject, $body, $fromEmail, $fromName, $reply, $attachments, $cc, $bcc, true, $m365Sender, $transport)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
            Audit::log('lead.mail.internal.sent', current_user_id(), 'lead', (string) $leadId, ['to' => $to, 'attachments' => $names, 'attach_pdf' => $attachPdf, 'from' => $fromEmail, 'sender_mailbox_id' => (int) ($m365Sender['id'] ?? 0), 'sender_connection_id' => (int) ($m365Sender['connection_id'] ?? 0)]);
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
        LeadMailWriteScope::append($pdo,'lead_mail_log',['lead_id' => $leadId, 'sent_by' => current_user_id() ?: null, 'to_email' => $to, 'cc_email' => $cc, 'subject' => $subject, 'body' => $bodyRaw, 'attachment_names' => implode(', ', $names), 'status' => $status, 'error_message' => $error, 'sender_connection_id' => (int) ($m365Sender['connection_id'] ?? 0) ?: null, 'sender_mailbox_id' => (int) ($m365Sender['id'] ?? 0) ?: null, 'from_email' => $fromEmail]);
        return \App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.($status === 'sent' ? '&lead_mail_sent=1' : '&lead_mail_error='.urlencode($error)));
    }
}
