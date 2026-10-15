<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\CooperationAgreementService;
use App\Services\OfferCooperationPageService;
use DomainException;
use PDO;
use RuntimeException;

/** Read-only form preparation for the existing cooperation-creation workflow. */
final class TenantOfferCooperationPage
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function data(int $actor, int $tenant, int $offerId, array $currentUser, array $input = [], bool $isPost = false): array
    {
        if ($offerId < 1) throw new DomainException('Angebot fehlt.');
        if (!DatabaseSchema::tableExists($this->pdo, 'cooperation_agreements')
            || !DatabaseSchema::tableExists($this->pdo, 'tenant_cooperation_intro_settings')) {
            throw new RuntimeException('Kooperationsschema ist noch nicht vollständig vorbereitet.');
        }
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($actor, $tenant, $offerId, 'view');
        $scopeOffer = $access->offer($actor, $tenant, $offerId, 'cooperation.create');
        $access->customer($tenant, (int)$scopeOffer['customer_id']);
        $offer = CooperationAgreementService::offer($this->pdo, $offerId);
        if (!$offer || (int)($offer['tenant_id'] ?? 0) !== $tenant) {
            throw new DomainException('Angebot nicht verfügbar.');
        }
        $backUrl = '/system/offers/show?tenant='.$tenant.'&id='.$offerId;
        if (!CooperationAgreementService::isAccepted($offer)) {
            return ['state'=>'unavailable','offerId'=>$offerId,'tenantId'=>$tenant,'backUrl'=>$backUrl];
        }
        $existingAgreements = CooperationAgreementService::forOffer($this->pdo, $offerId);
        if ($existingAgreements) {
            return ['state'=>'existing','offerId'=>$offerId,'tenantId'=>$tenant,'backUrl'=>$backUrl,
                'existingAgreement'=>$existingAgreements[0]];
        }
        $contacts = CooperationAgreementService::customerContacts($this->pdo, (int)$offer['customer_id']);
        $internalContacts = CooperationAgreementService::wenzelContacts($this->pdo, $tenant);
        $tenantQuery = $this->pdo->prepare('SELECT code,name FROM app_tenants WHERE id=?');
        $tenantQuery->execute([$tenant]);
        $tenantRow = $tenantQuery->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Mandant nicht verfügbar.');
        if (!$isPost) {
            $input['intro_text'] = (new TenantCooperationIntroSettings($this->pdo))->introForOffer($tenant, $offer);
        } elseif (!array_key_exists('intro_text', $input)) {
            $input['intro_text'] = '';
        }
        $draft = OfferCooperationPageService::draft($this->pdo, $offer, $currentUser, $input,
            $contacts, $internalContacts, $isPost);
        return $draft + ['state'=>'create','offerId'=>$offerId,'tenantId'=>$tenant,
            'backUrl'=>$backUrl,'existingAgreements'=>[],
            'internalSignatoryLabel'=>$tenantRow['code']==='wenzel'
                ? 'Wenzel / Unterschrift' : (string)$tenantRow['name'].' / Unterschrift'];
    }
}
