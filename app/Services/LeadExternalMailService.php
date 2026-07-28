<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

final class LeadExternalMailService
{
    public function handle(): void
    {
        require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('offers.mail');
        $pdo = Database::pdo();
        wenzel_leads_schema_ensure($pdo);
        wenzel_lead_documents_schema_ensure($pdo);
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }

        $lead = wenzel_lead_full($pdo, $leadId);
        $docs = wenzel_lead_documents($pdo, $leadId);
        $user = Auth::user() ?: [];
        $recipientDefault = wenzel_valid_email_or_empty((string) ($lead['contact_email'] ?? ''));
        if ($recipientDefault === '') {
            $recipientDefault = wenzel_valid_email_or_empty((string) ($lead['customer_email'] ?? ''));
        }
        wenzel_m365_mail_schema_ensure($pdo);
        $senderOptions = wenzel_m365_sender_options($pdo, (int) current_user_id());
        $senderSelected = wenzel_m365_sender_selection($pdo, (int) current_user_id(), (int) ($_POST['sender_mailbox_id'] ?? 0), false);
        $subjectTemplate = offer_setting_value('lead_mail_external_subject', 'Unterlagen zu {lead.subject}');
        $bodyTemplate = offer_setting_value('lead_mail_external_body', "Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie die ausgewählten Unterlagen zu {lead.subject}.");
        $subjectDefault = strtr($subjectTemplate, wenzel_lead_mail_template_map($lead, $user, ''));
        $bodyDefault = wenzel_mail_template_textarea_value($bodyTemplate);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->send($pdo, $leadId, $lead, $docs, $user);
        }

        require dirname(__DIR__).'/Views/leads/send-external.php';
    }

    private function send(PDO $pdo, int $leadId, array $lead, array $docs, array $user): void
    {
        csrf_check();
        $to = wenzel_valid_email_or_empty((string) ($_POST['to_email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $bodyRaw = (string) ($_POST['body'] ?? '');
        $bodyPlain = trim(wenzel_editorjs_to_plain_text($bodyRaw));
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $_POST['document_ids'] ?? []), static fn(int $id): bool => $id > 0)));
        $status = 'failed';
        $error = '';
        $names = [];
        $m365Sender = [];
        $fromEmail = null;

        try {
            if ($to === '') {
                throw new RuntimeException('Eine gültige externe E-Mail-Adresse fehlt.');
            }
            if ($subject === '') {
                throw new RuntimeException('Betreff fehlt.');
            }
            if ($bodyPlain === '') {
                throw new RuntimeException('Nachrichtentext fehlt.');
            }
            if (!$selectedIds) {
                throw new RuntimeException('Mindestens ein Dokument muss ausgewählt werden.');
            }

            $selectedMap = array_fill_keys($selectedIds, true);
            $attachments = [];
            $storageRoot = realpath(wenzel_lead_storage_root());
            if ($storageRoot === false) {
                throw new RuntimeException('Lead-Dokumentenordner ist nicht verfügbar.');
            }
            foreach ($docs as $document) {
                $documentId = (int) ($document['id'] ?? 0);
                if (!isset($selectedMap[$documentId])) {
                    continue;
                }
                unset($selectedMap[$documentId]);
                $relativePath = ltrim(str_replace('\\', '/', (string) ($document['storage_path'] ?? '')), '/');
                $file = realpath($storageRoot.'/'.$relativePath);
                if ($file === false || !str_starts_with($file, $storageRoot.DIRECTORY_SEPARATOR) || !is_file($file) || !is_readable($file)) {
                    throw new RuntimeException('Dokument „'.(string) ($document['original_name'] ?? $documentId).'“ ist nicht verfügbar.');
                }
                $binary = file_get_contents($file);
                if ($binary === false) {
                    throw new RuntimeException('Dokument „'.(string) ($document['original_name'] ?? $documentId).'“ konnte nicht gelesen werden.');
                }
                $name = (string) ($document['original_name'] ?? 'Dokument');
                $attachments[] = ['name'=>$name, 'mime'=>(string) ($document['mime_type'] ?? 'application/octet-stream'), 'content'=>$binary];
                $names[] = $name;
            }
            if ($selectedMap) {
                throw new RuntimeException('Mindestens ein ausgewähltes Dokument gehört nicht zu diesem Lead.');
            }

            $body = wenzel_lead_mail_template_html($bodyRaw, $lead, $user, '');
            $body = wenzel_mail_apply_global_signature($body, [], $user);
            $body = wenzel_mail_body_with_eyebrow($body, wenzel_mail_template_eyebrow('lead_mail_external_eyebrow', 'Unterlagen'));
            [$fromEmail, $fromName, $reply, $m365Sender] = wenzel_m365_sender_context($pdo, (int) current_user_id(), (int) ($_POST['sender_mailbox_id'] ?? 0), $user);
            $bcc = trim((string) offer_setting_value('offer_mail_archive_bcc', ''));
            if (!wenzel_send_mail_with_attachments($to, $subject, $body, $fromEmail, $fromName, $reply, $attachments, '', $bcc, true, $m365Sender)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
            Audit::log('lead.mail.external.sent', current_user_id(), 'lead', (string) $leadId, ['to'=>$to, 'attachments'=>$names, 'from'=>$fromEmail, 'sender_mailbox_id'=>(int) ($m365Sender['id'] ?? 0), 'sender_connection_id'=>(int) ($m365Sender['connection_id'] ?? 0)]);
            wenzel_lead_notify_responsible($pdo, $leadId, (int) current_user_id(), 'Lead-Dokumente extern gesendet an '.$to.'.');
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }

        $statement = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:lead_id,:sent_by,:to_email,"",:subject,:body,:attachments,:status,:error,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())');
        $statement->execute([':lead_id'=>$leadId, ':sent_by'=>current_user_id() ?: null, ':to_email'=>$to, ':subject'=>$subject, ':body'=>$bodyRaw, ':attachments'=>implode(', ', $names), ':status'=>$status, ':error'=>$error, ':sender_connection_id'=>(int) ($m365Sender['connection_id'] ?? 0) ?: null, ':sender_mailbox_id'=>(int) ($m365Sender['id'] ?? 0) ?: null, ':from_email'=>$fromEmail]);
        redirect('/admin/leads/show?id='.$leadId.($status === 'sent' ? '&lead_external_mail_sent=1' : '&lead_external_mail_error='.urlencode($error)));
    }
}
