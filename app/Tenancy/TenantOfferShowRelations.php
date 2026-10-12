<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\CooperationAgreementService;
use App\Services\CustomerPriceListService;
use DomainException;
use PDO;

/** Existing price-list usage and cooperation references in an authorized offer read snapshot. */
final class TenantOfferShowRelations
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Offer relations require a snapshot transaction.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        $customerPriceListUsage = $relationErrors = [];
        try {
            // source_offer_id is the canonical tenant boundary. Do not search all lists of
            // the shared customer or read/recalculate their saved item prices here.
            $rows = CustomerPriceListService::usageForOffer($this->pdo, $id);
            foreach ($rows as $row) {
                if ((int)$row['customer_id'] !== (int)$offer['customer_id']) {
                    throw new DomainException('Preisliste und Quellangebot gehören nicht zum selben Unternehmen.');
                }
            }
            $customerPriceListUsage = $rows;
        } catch (\Throwable $error) {
            // Publish no partial or foreign list metadata when the relationship is inconsistent.
            $relationErrors[] = 'Preislistenbezug konnte nicht geprüft werden.';
            error_log('Tenant offer price-list relation: '.get_class($error));
        }
        $canViewOfferCooperation = (new OfferObjectPermission($this->pdo))->permits($actor, $tenant, $id, 'action.offers.cooperation.open');
        // Same projection/order as latestForOffer, without that method's schema/default writes.
        $cooperationAgreementRow = $canViewOfferCooperation
            ? (CooperationAgreementService::forOffer($this->pdo, $id)[0] ?? []) : [];
        $cooperationAgreementId = (int)($cooperationAgreementRow['id'] ?? 0);
        $cooperationAgreementNumber = (string)($cooperationAgreementRow['agreement_number'] ?? '');
        return compact('customerPriceListUsage', 'relationErrors', 'canViewOfferCooperation',
            'cooperationAgreementRow', 'cooperationAgreementId', 'cooperationAgreementNumber');
    }
}
