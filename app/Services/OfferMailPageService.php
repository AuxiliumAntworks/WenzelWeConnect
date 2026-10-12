<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use App\Views\ViewRenderer;

final class OfferMailPageService
{
    public function data(\PDO $pdo, int $id, array $user, string $mailMode, int $senderMailboxId): array
    {
        OfferApprovalSchemaService::ensure($pdo);
        if (!\App\Core\DatabaseSchema::tableExists($pdo, 'offer_mail_log')) { return ['error'=>'migration']; }
        $stmt=$pdo->prepare('SELECT o.*, c.name AS customer_name, c.customer_logo_path, c.email AS customer_email, cc.email AS contact_email, cc.salutation AS contact_salutation, cc.title AS contact_title, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.first_name, cc.last_name FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id'); $stmt->execute([':id'=>$id]); $offer=$stmt->fetch(); if (!$offer) { return ['error'=>'missing']; }
        if ($mailMode !== 'internal' && !OfferApprovalService::customerSendAllowed($offer,$pdo,(int)($user['id']??0))) { return ['error'=>'approval', 'id'=>$id]; }
        \App\Services\M365ConnectionSchemaService::ensure($pdo);$senderOptions=\App\Services\M365SenderService::options($pdo,(int)($user['id'] ?? 0));$senderSelected=\App\Services\M365SenderService::selection($pdo,(int)($user['id'] ?? 0),$senderMailboxId,false,TenantMailTemplateStore::forRecord($pdo,$offer));
        $toDefault = $mailMode === 'internal' ? trim((string)($user['email'] ?? '')) : trim((string)($offer['contact_email'] ?: $offer['customer_email']));
        $internalRecipients = $mailMode === 'internal' ? OfferMailRecipientService::users($pdo) : [];
        $ccDefault = $mailMode === 'internal' ? '' : \App\Services\OfferCustomerContactService::ccEmails($pdo, $id);
        $replyToDefault=\App\Services\MailSenderService::replyTo($user);
        $archiveBcc=trim((string)OfferSettingStore::get($pdo, 'offer_mail_archive_bcc',''));
        $subjectDefault=\App\Services\OfferMailTemplateService::plain($mailMode === 'internal' ? OfferSettingStore::get($pdo, 'offer_mail_internal_subject','Interne Prüfung: Angebot {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer)) : ($mailMode === 'link' ? OfferSettingStore::get($pdo, 'offer_mail_link_subject','Ihr Angebotslink {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer)) : OfferSettingStore::get($pdo, 'offer_mail_default_subject','Ihr Angebot {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer))),$offer,$user);
        $bodyDefaultRaw = $mailMode === 'internal' ? OfferSettingStore::get($pdo, 'offer_mail_internal_body','Hallo,\n\nbitte das Angebot {offer.number} intern prüfen/freigeben.\n\nKunde: {customer.name}\nAngebot: {offer.title}\n\nAngebot im System: {offer.admin_url}\n\nFreundliche Grüße\n{user.name}', TenantMailTemplateStore::forRecord($pdo, $offer)) : ($mailMode === 'link' ? OfferSettingStore::get($pdo, 'offer_mail_link_body','{{customer_salutation_formal}},\n\nunter folgendem Link können Sie unser Angebot {offer.number} - {offer.title} im Kundenportal abrufen, herunterladen und direkt darauf rückmelden.\n\nAngebot aufrufen unter {offer.portal_url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\n{user.name}', TenantMailTemplateStore::forRecord($pdo, $offer)) : OfferSettingStore::get($pdo, 'offer_mail_default_body','Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFreundliche Grüße\n{user.name}', TenantMailTemplateStore::forRecord($pdo, $offer)));
        $bodyDefault=\App\Services\OfferMailTemplateService::plain($bodyDefaultRaw,$offer,$user);
        $logs=(function() use($pdo,$id){$st=$pdo->prepare('SELECT l.*, u.name AS user_name FROM offer_mail_log l LEFT JOIN users u ON u.id=l.sent_by WHERE l.offer_id=:id ORDER BY l.created_at DESC'); $st->execute([':id'=>$id]); return $st->fetchAll();})();
        $transportLabel=MailTransportFactory::offerLabel();
        $userCopyEnabled=OfferSettingStore::get($pdo, 'offer_mail_user_copy_enabled', '1') === '1';
        $userCopyPrefix=OfferSettingStore::get($pdo, 'offer_mail_user_copy_subject_prefix', 'Kundenmail: ');
        unset($pdo);
        return ['error'=>''] + get_defined_vars();
    }
}
