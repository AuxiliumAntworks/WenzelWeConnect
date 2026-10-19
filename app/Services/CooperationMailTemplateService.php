<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class CooperationMailTemplateService
{
    public const SUBJECT='Ihre Kooperationsvereinbarung {cooperation.number}';
    public const BODY="{customer.salutation_formal},\n\nanbei erhalten Sie die Kooperationsvereinbarung {cooperation.number} zu unserem Angebot {offer.number}.\n\nFür Rückfragen stehen wir Ihnen gerne zur Verfügung.\n\nFreundliche Grüße\n{user.name}";

    public static function values(array $data): array
    {
        $o=$data['offer']; $a=$data['agreement']; $u=$data['user'];
        return OfferTextVariableService::withBraceAliases([
            '{cooperation.number}'=>(string)$a['agreement_number'],
            '{offer.number}'=>(string)$a['original_offer_number'],
            '{offer.title}'=>(string)($o['title']??''),
            '{customer.name}'=>(string)$o['customer_name'],
            '{customer.salutation_formal}'=>OfferTextVariableService::salutationFormal($o,false),
            '{user.name}'=>(string)($u['name']??''),'{user.email}'=>(string)($u['email']??''),
        ]);
    }

    public static function defaults(PDO $pdo,array $data): array
    {
        $tenant=$data['tenant']; $map=self::values($data);
        return [
            'subject'=>MailEditorService::plainWithMap(TenantMailTemplateStore::read($pdo,'cooperation_mail_subject',self::SUBJECT,$tenant),$map),
            // Keep formatting and Editor.js structure when inserting the saved proposal.
            'body'=>MailEditorService::applyMap(TenantMailTemplateStore::read($pdo,'cooperation_mail_body',self::BODY,$tenant),$map),
        ];
    }

    public static function html(PDO $pdo,array $data,string $body): string
    {
        return TenantMailTemplateStore::within($pdo,$data['tenant'],static function()use($pdo,$data,$body):string {
            $html=OfferMailTemplateService::renderHtml($body,self::values($data));
            return MailFooterService::attach($html,'cooperation_mail',$data['tenant'],$pdo);
        });
    }
}
