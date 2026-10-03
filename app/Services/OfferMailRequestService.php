<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;

final class OfferMailRequestService
{
    public static function prepare(array $input, array $offer, array $user, string $mode, string $replyToDefault, string $archiveBcc, ?\PDO $pdo=null): array
    {
        if (!in_array($mode, ['pdf', 'link', 'internal'], true)) { throw new RuntimeException('Unbekannte Versandart.'); }
        if ($mode !== 'internal' && !OfferApprovalService::customerSendAllowed($offer,$pdo,(int)($user['id']??0))) { throw new RuntimeException('Das Angebot ist noch nicht freigegeben.'); }
        $to = trim((string)($input['to_email'] ?? ''));
        $subject = trim((string)($input['subject'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt oder ist ungültig.'); }
        if ($subject === '') { throw new RuntimeException('Betreff fehlt.'); }
        return [
            'to_email'=>$to, 'subject'=>$subject,
            'cc_email'=>trim((string)($input['cc_email'] ?? '')),
            'bcc_email'=>MailAddressService::merge(trim((string)($input['bcc_email'] ?? '')), $archiveBcc),
            'reply_to_email'=>trim((string)($input['reply_to_email'] ?? $replyToDefault)),
            'body'=>MailFooterService::attach(MailBadgeService::withBadge(OfferMailTemplateService::html((string)($input['body'] ?? ''), $offer, $user), MailBadgeService::offerMode($mode, $pdo?TenantMailTemplateStore::forRecord($pdo,$offer):null, $pdo)), 'offer_mail_'.($mode==='pdf'?'default':$mode), $pdo?TenantMailTemplateStore::forRecord($pdo,$offer):null, $pdo),
        ];
    }
}
