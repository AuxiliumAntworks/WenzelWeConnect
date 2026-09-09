<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class CustomerIntroductionService
{
    public static function send(array $user, PDO $pdo, int $contactId, string $subjectInput, string $bodyInput): array {
        \App\Services\LeadSchemaService::ensure($pdo);
        $st = $pdo->prepare('SELECT cc.*, c.name AS customer_name, c.main_customer_number, c.city AS customer_city FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
        $st->execute([':id'=>$contactId]);
        $contact = $st->fetch() ?: [];
        if (!$contact) { throw new RuntimeException('Kundenkontakt nicht gefunden.'); }
        $to = trim((string)($contact['email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Beim Kundenkontakt ist keine gültige E-Mail-Adresse hinterlegt.'); }
        $actorId = (int)($user['id'] ?? 0);
        $userId = (int)($actorId ?: 0);
        $subject = \App\Services\CustomerIntroductionTemplateService::subject($pdo, $actorId, $subjectInput, $contact, $user);
        $bodyHtml = \App\Services\CustomerIntroductionTemplateService::html($pdo, $actorId, $bodyInput, $contact, $user);
        [$fromEmail, $fromName, $replyTo] = \App\Services\MailSenderService::context($user);
        $bcc = trim((string)OfferSettingStore::get($pdo, 'offer_mail_archive_bcc', ''));
        $status = 'failed';
        $error = '';
        try {
            if (!\App\Services\MailDeliveryService::text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
        } catch (Throwable $mailError) {
            $error = $mailError->getMessage();
            throw $mailError;
        } finally {
            // Lead und Versandlog trotzdem nur bei erfolgreichem Versand anlegen; Fehler werden im Audit protokolliert.
        }

        $pdo->beginTransaction();
        try {
            $leadSubject = 'Vorstellung Wenzel Logistics an ' . \App\Services\CustomerContactNameService::display($contact);
            $leadCols = DatabaseSchema::columns($pdo, 'leads');
            $sourceRef = 'intro-contact-'.$contactId.'-'.date('YmdHis').'-'.bin2hex(random_bytes(3));
            $insert = $pdo->prepare('INSERT INTO leads (customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:contact_id,NULL,:responsible_user_id,:created_by,:updated_by,:lead_type_code,:status_code,:subject,NULL,:description,:result_text,NOW(),NOW(),NULL,NOW(),:source,:source_reference,:metadata_json,NOW(),NOW())');
            $insert->execute([
                ':customer_id'=>(int)$contact['customer_id'],
                ':contact_id'=>(int)$contact['id'],
                ':responsible_user_id'=>$userId ?: 1,
                ':created_by'=>$userId ?: null,
                ':updated_by'=>$userId ?: null,
                ':lead_type_code'=>'introduction',
                ':status_code'=>'completed',
                ':subject'=>$leadSubject,
                ':description'=>'Vorstellungsmail an Kundenkontakt gesendet.',
                ':result_text'=>'Vorstellung gesendet',
                ':source'=>'customer_contact_introduction',
                ':source_reference'=>$sourceRef,
                ':metadata_json'=>json_encode(['contact_email'=>$to,'mail_subject'=>$subject], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ]);
            // Der Audit-Wrapper kann nach dem INSERT selbst Datensätze schreiben.
            // PDO::lastInsertId() kann dadurch die ID eines Audit-Datensatzes statt der Lead-ID liefern.
            // Die source_reference ist eindeutig und wird deshalb verbindlich zur Rückauflösung verwendet.
            $leadResolve = $pdo->prepare('SELECT id FROM leads WHERE source=:source AND source_reference=:source_reference LIMIT 1');
            $leadResolve->execute([':source'=>'customer_contact_introduction', ':source_reference'=>$sourceRef]);
            $leadId = (int)($leadResolve->fetchColumn() ?: 0);
            if ($leadId < 1) { throw new RuntimeException('Lead konnte nach Versand nicht eindeutig aufgelöst werden.'); }
            $entryText = "Vorstellungsmail an Kundenkontakt gesendet.\n\nAn: ".$to."\nBetreff: ".$subject;
            $entry = $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,:result_code,NULL,NOW(),NOW())');
            $entry->execute([':lead_id'=>$leadId, ':user_id'=>$userId ?: null, ':entry_text'=>$entryText, ':result_code'=>'offer']);
            if (DatabaseSchema::tableExists($pdo, 'lead_mail_log')) {
                $log = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,created_at) VALUES (:lead_id,:sent_by,:to_email,:cc_email,:subject,:body,:attachments,:status,:error,NOW())');
                $log->execute([':lead_id'=>$leadId, ':sent_by'=>$userId ?: null, ':to_email'=>$to, ':cc_email'=>'', ':subject'=>$subject, ':body'=>\App\Services\MailEditorService::plainFromHtml($bodyHtml), ':attachments'=>'', ':status'=>$status, ':error'=>$error]);
            }
            Audit::log('customer_contact.introduction.sent', $userId, 'lead', (string)$leadId, ['contact_id'=>$contactId,'to'=>$to]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$leadId,$userId);
        return ['lead_id'=>$leadId, 'to'=>$to, 'subject'=>$subject];
    }
}
