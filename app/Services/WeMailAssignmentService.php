<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use App\Core\Audit;

final class WeMailAssignmentService
{
    public static function assign(array $context, string $messageId, string $target, int $targetId, string $content, int $customerId = 0, int $contactId = 0): array
    {
        $pdo = $context['pdo'];
        $mailContext=$target==='lead'?self::leadContext($context):null;
        WeMailAssignmentSelectionService::validateTarget($pdo, $target, $targetId, $customerId,$mailContext?->access);
        if ($target === 'lead') { LeadMailContactService::validate($pdo, $customerId, $contactId); }
                if ($target === 'lead') {
                    \App\Services\LeadDataService::find($pdo, $targetId,$mailContext?->access);
                    $importMode = $content === 'mail' ? 'mail_with_attachments' : 'attachments_only';
                    $result = \App\Services\LeadMailImportService::import((int)$context['user_id'], $pdo, $targetId, $messageId, true, (int)$context['selection']['connection_id'], (int)$context['selection']['mailbox_id'], (string)$context['selection']['folder_id'], $importMode, customerContactId: $contactId);
                    Audit::log($content === 'mail' ? 'wemail.message.assigned_to_lead' : 'wemail.attachments.assigned_to_lead', (int)$context['user_id'], 'lead', (string)$targetId, ['message_id'=>$messageId, 'count'=>(int)($result['attachments'] ?? 0), 'import_mode'=>$importMode]);
                    return ['count'=>(int)($result['attachments'] ?? 0),'tenant_id'=>$mailContext?->access->tenant];
                }
                $files = \App\Services\WeMailAttachmentService::messageFileAttachments($context, $messageId);
                $stored = 0;
                foreach ($files as $file) {
                    CustomerDocumentService::storeExternalBytes($pdo, $targetId, (string)$file['name'], (string)$file['mime'], (string)$file['binary'], (int)$context['user_id']);
                    $stored++;
                }
                if ($stored < 1) { throw new RuntimeException('Diese Nachricht enthält keine speicherbaren Dateianhänge.'); }
                Audit::log('wemail.attachments.assigned_to_customer', (int)$context['user_id'], 'customer', (string)$targetId, ['message_id'=>$messageId, 'count'=>$stored]);
                return ['count'=>$stored];
    }
    public static function pageData(array $context, string $messageId, string $target = 'lead', int $targetId = 0, int $customerId = 0, ?int $contactId = null): array
    {
        $pdo = $context['pdo']; $mailbox = $context['selection']['mailbox'];
        $mailContext=$target==='lead'?self::leadContext($context):null;
        $access = $mailContext?->token()??\App\Services\M365ConnectionTokenService::accessToken($pdo, (int)$context['user_id'], (int)$context['selection']['connection_id']);
        $message = \App\Services\GraphClient::request('GET', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'?%24select='.\rawurlencode('id,subject,hasAttachments,from,toRecipients,ccRecipients'), $access);
        return ['message'=>$message]+WeMailAssignmentSelectionService::initial($pdo,$message,$mailbox,$context['user']??[],$target,$targetId,$customerId,$contactId,$mailContext?->access);
    }

    private static function leadContext(array $context): ?LeadMailTenantContext
    {
        if(!\App\Tenancy\LeadTenantMode::enabled())return null;
        return LeadMailTenantContext::resolve($context['pdo'],(int)$context['user_id'],(int)$context['selection']['connection_id'],(int)$context['selection']['mailbox_id']);
    }
}
