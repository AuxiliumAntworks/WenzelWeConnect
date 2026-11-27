<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use App\Services\{ApplicationUrlService, MailCompanyVariableService, MailEditorService, MailLogoService, OfferMailTemplateDataService, OfferMailVariableMap, OfferTextVariableService, TenantMailTemplateStore};
use PDO;

/** Complete plain mail defaults in one authorized, fresh, read-only snapshot. Never sends. */
final class TenantOfferMailPreparation
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offerId, string $mode): array
    {
        return $this->within($actor,$tenant,$offerId,$mode,static fn(array $offer,array $user,array $prepared):array=>$prepared);
    }

    /** Compose in the authorized snapshot. A submitted body bypasses unused default templates and stays in its original format. */
    public function within(int $actor, int $tenant, int $offerId, string $mode, callable $compose, ?string $submittedBody = null): mixed
    {
        $action = match ($mode) {
            'pdf'=>'pdf.send', 'link'=>'link.send', 'internal'=>'internal.send',
            default=>throw new \DomainException('Unbekannte Versandart.'),
        };
        // Shared legacy display helpers still use Database. Do not mix connections or mutate that singleton.
        if (Database::optionalPdo() !== $this->pdo) {
            throw new \LogicException('Mail preparation and display helpers must share one connection.');
        }
        return (new TenantOfferMailSignatures($this->pdo))->within($actor,$tenant,$offerId,$action,
            function (array $offer, array $signatures) use ($actor,$tenant,$offerId,$mode,$compose,$submittedBody): mixed {
                $pdo=$this->pdo;
                (new TenantOfferAccess($pdo))->customer($tenant,(int)$offer['customer_id']);
                $s=$pdo->prepare('SELECT c.name AS customer_name,c.email AS customer_email,
                    cc.id AS selected_contact_id,cc.email AS contact_email,cc.salutation AS contact_salutation,
                    cc.title AS contact_title,cc.first_name AS contact_first_name,cc.last_name AS contact_last_name,
                    cc.first_name,cc.last_name
                    FROM customers c LEFT JOIN customer_contacts cc ON cc.id=? AND cc.customer_id=c.id WHERE c.id=?');
                $s->execute([(int)($offer['customer_contact_id']??0),(int)$offer['customer_id']]);
                $customer=$s->fetch(PDO::FETCH_ASSOC);
                if (!$customer || ((int)($offer['customer_contact_id']??0)>0 && !$customer['selected_contact_id'])) {
                    throw new \DomainException('Der Hauptansprechpartner gehört nicht zum Unternehmen des Angebots. Bitte die Zuordnung prüfen.');
                }
                unset($customer['selected_contact_id']);
                $offer+=$customer;
                $s=$pdo->prepare('SELECT cc.*,occ.is_primary,occ.receive_email,occ.sort_order
                    FROM offer_customer_contacts occ JOIN offers o ON o.id=occ.offer_id AND o.tenant_id=?
                    JOIN customer_contacts cc ON cc.id=occ.customer_contact_id AND cc.customer_id=o.customer_id
                    WHERE o.id=? ORDER BY occ.is_primary DESC,occ.sort_order,cc.last_name,cc.first_name,cc.id');
                $s->execute([$tenant,$offerId]);
                $contacts=$s->fetchAll(PDO::FETCH_ASSOC);
                $s=$pdo->prepare('SELECT id,name,email FROM users WHERE id=?');$s->execute([$actor]);
                $user=$s->fetch(PDO::FETCH_ASSOC);
                if ($submittedBody === null) {
                    $templates=(new TenantOfferMailTemplates($pdo))->inSnapshot($actor,$tenant,$offerId,$mode);
                } else {
                    // Submitted text replaces the form default; unused templates impose no link permission.
                    $needsPortal=preg_match('/\{\{?offer[._](?:portal_url|url)\}\}?/',MailEditorService::html($submittedBody))===1;
                    $action=match($mode){'pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send'};
                    // Link mail: render a marker that the delivery replaces by the newly created customer link.
                    $templates=['subjectTemplate'=>'','bodyTemplate'=>$submittedBody,
                        'portalVariablesRequired'=>$needsPortal,'portalUrl'=>!$needsPortal?null:($mode==='link'
                            ? TenantOfferMailMode::MARKER
                            : TenantOfferMailPortalContext::inSnapshot($pdo,$actor,$tenant,$offerId,$action))];
                }
                $values=TenantMailTemplateStore::within($pdo,$tenant,static function () use ($pdo,$offer,$user,$signatures,$templates,$contacts,$offerId): array {
                    $company=OfferMailTemplateDataService::companyValues($offer);
                    return OfferMailVariableMap::build($offer,$user,$signatures['user_signature'],
                        $signatures['processor'],$signatures['sales'],$signatures['processor_signature'],$signatures['sales_signature'],
                        $company,$templates['portalUrl']??'',ApplicationUrlService::offer($pdo,$_SERVER,$offerId),
                        MailLogoService::signatureUrl((string)($company['logo_url']??'')),
                        OfferTextVariableService::salutationFormal($offer,true,$contacts),
                        OfferTextVariableService::salutationFormal($offer,false,$contacts),
                        MailCompanyVariableService::values($pdo,$offer),
                        \App\Services\UserPhoneVariableService::fromValues($signatures['user_values']));
                });
                // A template without portal variables must never expose those aliases through the result.
                if (!$templates['portalVariablesRequired']) {
                    foreach (array_keys($values) as $key) {
                        if (preg_match('/^\{\{?offer[._](?:portal_url|url)\}\}?$/D',$key)) { unset($values[$key]); }
                    }
                }
                $plain=static fn(string $text):string=>MailEditorService::plainWithMap($text,$values,true);
                $prepared = $templates+['subjectDefault'=>$plain($templates['subjectTemplate']),
                    'bodyDefault'=>$submittedBody ?? $plain($templates['bodyTemplate']),'values'=>$values];
                return $compose($offer,$user,$prepared);
            });
    }
}
