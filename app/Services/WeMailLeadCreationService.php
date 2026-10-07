<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class WeMailLeadCreationService
{
    public static function create(PDO $pdo, int $currentUserId, array $input, array $message, string $messageId, array $mailbox, array $sender, string $sourceReference, int $connectionId, int $mailboxId, string $folderId, string $bodyText, ?string $mailDate): array
    {

        $customerId = (int)($input['customer_id'] ?? 0);
        $contactId = (int)($input['customer_contact_id'] ?? 0);
        $responsibleUserId = (int)($input['responsible_user_id'] ?? 0) ?: $currentUserId;
        $subject = trim((string)($input['subject'] ?? ''));
        $status = trim((string)($input['status_code'] ?? 'open'));
        if (!array_key_exists($status, \App\Services\LeadCatalogService::statuses($pdo))) {
            $status = 'open';
        }
        $followUpRaw = trim((string)($input['follow_up_at'] ?? ''));
        $followUp = $followUpRaw !== '' ? str_replace('T', ' ', $followUpRaw).(strlen($followUpRaw) === 16 ? ':00' : '') : null;
        $importMode = \App\Services\LeadMailMessageService::importMode((string)($input['import_mode'] ?? ''), true);
        if ($customerId < 1 || $subject === '') {
            throw new \InvalidArgumentException('Kunde und Betreff sind erforderlich.');
        }
        if ($contactId > 0) {
            $contactCheck = $pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:contact_id LIMIT 1');
            $contactCheck->execute([':contact_id' => $contactId]);
            if ((int)($contactCheck->fetchColumn() ?: 0) !== $customerId) {
                $contactId = 0;
            }
        }

        $mailContext=LeadMailTenantContext::resolve($pdo,$currentUserId,$connectionId,$mailboxId);
        $ownsTransaction=!$pdo->inTransaction();
        if($ownsTransaction)$pdo->beginTransaction();
        try {
        if($mailContext) {
            $mailContext->revalidate();$mailContext->access->requireCreate();
            $mailContext->access->validateReferences($customerId,$contactId,0,0,0);
            if(!(new \App\Tenancy\LeadRecordAccess($pdo,$responsibleUserId,$mailContext->access->tenant))->allowed())throw new RuntimeException('Der Verantwortliche ist für diesen Mandanten nicht zugriffsberechtigt.');
            $prior=$mailContext->existing($sourceReference,true);
            if($prior>0){if($ownsTransaction)$pdo->commit();return ['leadId'=>$prior,'importMode'=>$importMode,'warning'=>''];}
            $sourceReference=$mailContext->reference($sourceReference);
        }
        $existing = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_mail" AND source_reference=:reference LIMIT 1');
        $existing->execute([':reference'=>$sourceReference]);
        $existingId = (int)($existing->fetchColumn() ?: 0);
        if ($existingId > 0) { if($mailContext)$mailContext->access->requireRecord($existingId,true);if($ownsTransaction)$pdo->commit();return ['leadId'=>$existingId, 'importMode'=>$importMode, 'warning'=>'']; }
        $metadata = [
            'origin' => 'outlook_mail',
            'source_binding_id'=>(int)($mailContext?->binding['id']??0),
            'source_connection_id' => $connectionId,
            'source_mailbox_id' => $mailboxId,
            'source_mailbox_address' => (string)$mailbox['mailbox_address'],
            'source_folder_id' => $folderId,
            'graph_message_id' => (string)($message['id'] ?? $messageId),
            'internet_message_id' => (string)($message['internetMessageId'] ?? ''),
            'conversation_id' => (string)($message['conversationId'] ?? ''),
            'sender_name' => (string)$sender['name'],
            'sender_email' => (string)$sender['email'],
            'import_mode' => $importMode,
            'datetime_schema_version' => 2,
            'datetime_timezone' => defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna',
        ];
        $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, 'outlook', (int)($mailContext?->binding['id']??0));
        $insert = $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:contact_id,NULL,:responsible_user_id,:created_by,:updated_by,"mail",:status_code,:subject,:description,NULL,:start_at,NULL,:follow_up_at,:completed_at,"outlook_mail",:source_reference,:metadata_json,NOW(),NOW())');
        $insert->execute([
            ':customer_id' => $customerId,
            ':contact_id' => $contactId ?: null,
            ':responsible_user_id' => $responsibleUserId,
            ':created_by' => $currentUserId ?: null,
            ':updated_by' => $currentUserId ?: null,
            ':status_code' => $status,
            ':subject' => $subject,
            ':description' => $importMode === 'attachments_only' ? '' : $bodyText,
            ':start_at' => $mailDate,
            ':follow_up_at' => $followUp,
            ':completed_at' => \App\Services\LeadCatalogService::isClosed($pdo, $status) ? date('Y-m-d H:i:s') : null,
            ':source_reference' => $sourceReference,
            ':metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $resolve = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_mail" AND source_reference=:resolve_reference LIMIT 1');
        $resolve->execute([':resolve_reference' => $sourceReference]);
        $leadId = (int)($resolve->fetchColumn() ?: 0);
        if ($leadId < 1) {
            throw new RuntimeException('Der Lead wurde gespeichert, konnte aber nicht eindeutig ermittelt werden.');
        }

        if($ownsTransaction)$pdo->commit();
        }catch(Throwable $error){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $error;}

        $warning = '';
        try {
            $importResult = \App\Services\LeadMailImportService::import($currentUserId, $pdo, $leadId, $messageId, $importMode !== 'mail_only', $connectionId, $mailboxId, $folderId, $importMode, notify:false);
            if (!empty($importResult['errors'])) {
                $warning = implode(' | ', $importResult['errors']);
            }
        } catch (Throwable $importError) {
            $warning = 'Lead wurde angelegt, die vollständige E-Mail konnte jedoch nicht als Verlauf importiert werden: '.$importError->getMessage();
            error_log('Lead mail inbox import '.$leadId.': '.$importError->getMessage());
        }
        Audit::log('lead.created_from_outlook_mail', $currentUserId ?: null, 'lead', (string)$leadId, ['message_id' => $messageId, 'connection_id' => $connectionId, 'mailbox_id' => $mailboxId, 'mailbox' => (string)$mailbox['mailbox_address'], 'sender_email' => $sender['email'], 'customer_id' => $customerId, 'contact_id' => $contactId, 'import_mode' => $importMode]);
        CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$leadId,$currentUserId);
        return compact('leadId', 'importMode', 'warning');
    }
}
