<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{ApplicationUrlService, MailBadgeService, MailEditorService, MailFooterService, MailLogoService, MailSignatureService, MailStyleService, OfferCompanySignatureService, OfferMailTemplateService, SettingsReader, SystemMailTemplateService, TenantMailConfiguration, TenantMailTemplateStore};
use PDO;

/** HTML composition of defaults or edited messages; no recipients, transport, writes or later send authority. */
final class TenantOfferMailHtml
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offerId, string $mode): array
    {
        return $this->compose($actor,$tenant,$offerId,$mode,null);
    }

    /** Preserve submitted subject and body semantics of OfferMailRequestService. */
    public function submitted(int $actor, int $tenant, int $offerId, string $mode, array $input): array
    {
        if (!is_string($input['subject']??null) || !is_string($input['body']??null)) {
            throw new \InvalidArgumentException('Ungültige Versanddaten.');
        }
        $subject=trim($input['subject']);
        if ($subject==='') { throw new \InvalidArgumentException('Betreff fehlt.'); }
        return $this->compose($actor,$tenant,$offerId,$mode,['subject'=>$subject,'body'=>$input['body']]);
    }

    private function compose(int $actor, int $tenant, int $offerId, string $mode, ?array $input): array
    {
        return (new TenantOfferMailPreparation($this->pdo))->within($actor,$tenant,$offerId,$mode,
            function (array $offer,array $user,array $prepared) use ($actor,$tenant,$offerId,$mode,$input): array {
                $pdo=$this->pdo;
                return TenantMailTemplateStore::within($pdo,$tenant,static function () use ($pdo,$actor,$tenant,$offerId,$mode,$offer,$prepared,$input): array {
                    // Before configuration activation only the established legacy owner can use global appearance.
                    if (!TenantMailConfiguration::active($pdo) && $tenant!==TenantMailTemplateStore::legacyTenantId($pdo)) {
                        throw new \DomainException('Mandantenbezogene Mailgestaltung ist noch nicht freigeschaltet.');
                    }
                    // The shared append rule keeps an already embedded signature; do not authorize unused configured text.
                    $bodyHtml=OfferMailTemplateService::renderHtml($prepared['bodyDefault'],$prepared['values']);
                    $enabled=SettingsReader::offer($pdo,'offer_mail_signature_enabled','1')==='1' && stripos($bodyHtml,'w-mail-signature')===false;
                    $textRaw=$enabled?trim(SettingsReader::offer($pdo,'offer_mail_signature_text','')):'';
                    $values=$prepared['values'];
                    // htmlWithMap preserves ordinary HTML attribute links; inspect the rendered signature,
                    // not the plain-text conversion which removes href targets in Editor.js content.
                    $needsSignatureLink=$textRaw!=='' && preg_match('/\{\{?offer[._](?:portal_url|url)\}\}?/',MailEditorService::html($textRaw))===1;
                    if ($needsSignatureLink && !$prepared['portalVariablesRequired']) {
                        $action=match($mode){'pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send'};
                        $url=$mode==='link'?TenantOfferMailMode::MARKER:TenantOfferMailPortalContext::inSnapshot($pdo,$actor,$tenant,$offerId,$action);
                        $admin=ApplicationUrlService::offer($pdo,$_SERVER,$offerId);
                        foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url'] as $key) {
                            $value=str_contains($key,'portal_url')?$url:($url!==''?$url:$admin);
                            $values['{'.$key.'}']=$value;$values['{{'.$key.'}}']=$value;
                        }
                    }
                    $signature='';
                    if ($enabled) {
                        $logo=trim(SettingsReader::offer($pdo,'offer_mail_signature_logo_url',''));
                        $company=OfferCompanySignatureService::values($pdo,$offer,[],$_SERVER);
                        if (trim((string)($company['logo_url']??''))!=='') { $logo=trim((string)$company['logo_url']); }
                        $signature=MailSignatureService::render($textRaw,MailLogoService::signatureUrl($logo),
                            max(20,min(180,(int)SettingsReader::offer($pdo,'offer_mail_signature_logo_height','52'))),
                            MailStyleService::signature(),$values);
                    }
                    // The existing form submits the resolved plain default, not its original Editor.js JSON.
                    $body=MailSignatureService::append($bodyHtml,$signature);
                    $body=MailFooterService::attach(MailBadgeService::withBadge($body,MailBadgeService::offerMode($mode,$tenant,$pdo)),
                        'offer_mail_'.($mode==='pdf'?'default':$mode),$tenant,$pdo);
                    $subject=$input['subject']??$prepared['subjectDefault'];
                    [$html,$isHtml]=SystemMailTemplateService::prepare($subject,$body,true);
                    // Also cover literal links already resolved when a form was opened, and links in signatures/footers.
                    TenantOfferMailLinks::assertInSnapshot($pdo,$actor,$tenant,$offerId,$mode,$subject,$html);
                    return ['subject'=>$subject,'body'=>$html,'html'=>$isHtml,
                        'signaturePortalVariablesRequired'=>$needsSignatureLink,
                        ...($input!==null?['content_hash'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$offerId)]:[])];
                });
            },$input['body']??null);
    }
}
