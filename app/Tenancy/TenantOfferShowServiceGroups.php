<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferEditLockService;
use App\Services\OfferServiceGroupViewData;
use DomainException;
use PDO;

/** Existing group display/revision in the caller's authorized read snapshot; no mutations. */
final class TenantOfferShowServiceGroups
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Offer service groups require a snapshot transaction.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        $canEdit = !OfferEditLockService::isLocked($offer)
            && (new OfferObjectPermission($this->pdo))->permits($actor, $tenant, $id, 'action.offers.edit');
        // Block definitions are the expressly shared global catalog. Group instances and
        // the revision remain scoped to the authorized offer, including deleted groups.
        // canEdit is display context, never authorization for a subsequent write request.
        return ['serviceGroupUi' => OfferServiceGroupViewData::forOffer($this->pdo, $id, $canEdit)];
    }
}
