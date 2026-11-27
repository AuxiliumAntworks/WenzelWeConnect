<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{ApplicationUrlService, MailBadgeService, MailEditorService, MailFooterService, MailLogoService, MailMessage, MailSignatureService, MailStyleService, OfferCompanySignatureService, OfferMailTemplateService, OfferSettingStore, SettingsReader, SystemMailTemplateService, TenantMailConfiguration, TenantMailTemplateStore, UserNotificationPreferenceService};
use PDO;

/** Read-only preparation of the existing contact-based notice. Neither sends nor reserves a delivery. */
final class TenantOfferSalesNoticePreparation
{
    private const LEGACY_SUBJECT = 'Angebot versendet: {offer.number} · {customer.name}';
    private const SUBJECT = 'Angebot versendet: {offer.number} · {offer.title} · {customer.name}';
    private const LEGACY_BODY = "Hallo {sales.name},\n\ndas Angebot {offer.number} wurde soeben an den Kunden versendet.\n\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";
    private const BODY = "Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";

    public function __construct(private readonly PDO $pdo) {}

    /**
     * Customer envelope must come from the prepared customer delivery, never directly from HTTP input.
     * Result is a preview, not authority to send: dispatch must bind it to a confirmed delivery and recheck access.
     */
    public function prepare(int $actor, int $tenant, int $offerId, MailMessage $customer, string $mode='pdf'): array
    {
        $action=TenantOfferMailMode::action($mode);
        if ($customer->tenantId !== $tenant) {
            throw new \DomainException('Kundenversand und Mandant stimmen nicht überein.');
        }
        return (new TenantOfferMailPreparation($this->pdo))->within($actor,$tenant,$offerId,$mode,
            function (array $offer,array $user,array $prepared) use ($actor,$tenant,$offerId,$customer,$mode,$action): array {
                return TenantMailTemplateStore::within($this->pdo,$tenant,function () use ($actor,$tenant,$offerId,$customer,$offer,$prepared,$mode,$action): array {
                    if (!TenantMailConfiguration::active($this->pdo) && $tenant!==TenantMailTemplateStore::legacyTenantId($this->pdo)) {
                        throw new \DomainException('Mandantenbezogene Mailgestaltung ist noch nicht freigeschaltet.');
                    }
                    $result=['assigned'=>0,'sent'=>0,'failed'=>0,'already_informed'=>0,'missing_email'=>0];
                    $s=$this->pdo->prepare('SELECT DISTINCT wc.id,wc.name,wc.email FROM offer_contact_assignments a
                        JOIN offers o ON o.id=a.offer_id AND o.tenant_id=?
                        JOIN wenzel_contacts wc ON wc.id=a.contact_id
                        WHERE o.id=? AND a.assignment_role="sales" AND wc.is_active=1 ORDER BY wc.sort_order,wc.name');
                    $s->execute([$tenant,$offerId]);$contacts=$s->fetchAll(PDO::FETCH_ASSOC);
                    $result['assigned']=count($contacts);$informed=[];$seen=[];$messages=[];
                    foreach (preg_split('/[,;]+/',$customer->to.','.$customer->cc.','.$customer->bcc) ?: [] as $email) {
                        $email=trim($email);
                        if (filter_var($email,FILTER_VALIDATE_EMAIL)) { $informed[strtolower($email)]=true; }
                    }
                    foreach ($contacts as $contact) {
                        // Internal-contact authorization is independent of an optional WeConnect user account.
                        (new TenantOfferAccess($this->pdo))->contact($tenant,(int)$contact['id']);
                        $email=trim((string)($contact['email']??''));
                        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) { $result['missing_email']++;continue; }
                        $key=strtolower($email);
                        if (isset($seen[$key])) { continue; }
                        $seen[$key]=true;
                        if (isset($informed[$key])) { $result['already_informed']++;continue; }
                        if (!UserNotificationPreferenceService::allowsEmail($this->pdo,$email,'offer_sent',(int)$contact['id'])) {
                            $result['disabled']=($result['disabled']??0)+1;continue;
                        }
                        $messages[]=['contact_id'=>(int)$contact['id'],'contact_name'=>(string)$contact['name'],
                            'message'=>$this->message($actor,$tenant,$offerId,$offer,$prepared['values'],$contact,$customer,$mode)];
                    }
                    return ['actor_id'=>$actor,'tenant_id'=>$tenant,'offer_id'=>$offerId,'result'=>$result,'messages'=>$messages,
                        'content_hash'=>(new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant,$offerId)];
                });
            },'');
    }

    private function message(int $actor,int $tenant,int $offerId,array $offer,array $values,array $contact,MailMessage $customer,string $mode='pdf'): MailMessage
    {
        $pdo=$this->pdo;$title=trim((string)($offer['title']??''));
        $subjectTemplate=OfferSettingStore::get($pdo,'offer_sales_sent_notice_subject',self::SUBJECT,$tenant);
        $bodyTemplate=OfferSettingStore::get($pdo,'offer_sales_sent_notice_body',self::BODY,$tenant);
        if (in_array($subjectTemplate,[self::LEGACY_SUBJECT,self::SUBJECT],true)) {
            $subjectTemplate='Angebot versendet: '.implode(' · ',array_filter([
                trim((string)($offer['offer_number']??'')),$title,trim((string)($offer['customer_name']??''))
            ],static fn(string $value):bool=>$value!==''));
        }
        if (in_array($bodyTemplate,[self::LEGACY_BODY,self::BODY],true)) { $bodyTemplate=$title!==''?self::BODY:self::LEGACY_BODY; }
        // Obtain existing portal variables only when the used templates or appended signature require them.
        $bodyHtml=OfferMailTemplateService::renderHtml($bodyTemplate,$values);
        $signatureEnabled=SettingsReader::offer($pdo,'offer_mail_signature_enabled','1')==='1' && stripos($bodyHtml,'w-mail-signature')===false;
        $signatureText=$signatureEnabled?trim(SettingsReader::offer($pdo,'offer_mail_signature_text','')):'';
        if (preg_match('/\{\{?offer[._](?:portal_url|url)\}\}?/',MailEditorService::html($subjectTemplate).' '.MailEditorService::html($bodyTemplate).' '.MailEditorService::html($signatureText))===1) {
            $url=TenantOfferMailPortalContext::inSnapshot($pdo,$actor,$tenant,$offerId,TenantOfferMailMode::action($mode));
            $admin=ApplicationUrlService::offer($pdo,$_SERVER,$offerId);
            foreach (['offer.portal_url','offer_portal_url','offer.url','offer_url'] as $key) {
                $value=str_contains($key,'portal_url')?$url:($url!==''?$url:$admin);
                $values['{'.$key.'}']=$value;$values['{{'.$key.'}}']=$value;
            }
            $bodyHtml=OfferMailTemplateService::renderHtml($bodyTemplate,$values);
        }
        $signature='';
        if ($signatureEnabled) {
            $logo=trim(SettingsReader::offer($pdo,'offer_mail_signature_logo_url',''));
            $company=OfferCompanySignatureService::values($pdo,$offer,[],$_SERVER);
            if (trim((string)($company['logo_url']??''))!=='') { $logo=trim((string)$company['logo_url']); }
            $signature=MailSignatureService::render($signatureText,MailLogoService::signatureUrl($logo),
                max(20,min(180,(int)SettingsReader::offer($pdo,'offer_mail_signature_logo_height','52'))),MailStyleService::signature(),$values);
        }
        $plainMap=['{sales.name}'=>trim((string)$contact['name'])?:'Kundenbetreuer','{sales.email}'=>trim((string)$contact['email']),
            '{mail.to}'=>$customer->to,'{mail.subject}'=>$customer->subject];
        $subject=trim(strtr(MailEditorService::plainWithMap($subjectTemplate,$values,true),$plainMap));
        $body=strtr(MailSignatureService::append($bodyHtml,$signature),array_map(static fn(string $value):string=>e($value),$plainMap));
        $badge=MailBadgeService::value('offer_sales_sent_notice_eyebrow','Neues Angebot',$tenant,$pdo);
        if ($badge==='Angebot versendet') { $badge='Neues Angebot'; }
        $body=MailFooterService::attach(MailBadgeService::withBadge($body,$badge),'offer_sales_sent_notice',$tenant,$pdo);
        [$body,$html]=SystemMailTemplateService::prepare($subject,$body,true,['customer'=>trim((string)($offer['customer_name']??''))?:'Kunde','title'=>$title]);
        // Mirror the existing MailDeliveryService text entry, including the disabled-frame case.
        [$body,$html]=SystemMailTemplateService::prepare($subject,$body,$html);
        TenantOfferMailLinks::assertInSnapshot($pdo,$actor,$tenant,$offerId,$mode,$subject,$body);
        return new MailMessage(trim((string)$contact['email']),$subject,$body,$customer->fromEmail,$customer->fromName,
            $customer->replyTo,'','',$html,[],'text',$tenant);
    }
}
