<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferApprovalDataService;
use App\Services\OfferEditLockService;
use App\Services\OfferRejectionService;
use App\Services\OfferStatusService;
use DomainException;
use PDO;

/** Existing status/rejection/approval display data. No state transition or schema maintenance. */
final class TenantOfferShowState
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Offer state display requires a snapshot transaction.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        $selection = OfferStatusService::selection(OfferStatusService::options($this->pdo, false), (string)($offer['status'] ?? 'draft'));
        $offerRejectionReasons = OfferRejectionService::options($this->pdo, true, false);
        $canViewOfferApprovals = (new OfferObjectPermission($this->pdo))->permits($actor, $tenant, $id, 'action.offers.approval.view');
        // Historical approvers/actors stay attached to their decision even after deactivation or
        // later contact reassignment, as in the already scoped approval-history reader.
        $approvalRows = $canViewOfferApprovals ? OfferApprovalDataService::rows($this->pdo, $id) : [];
        return [
            'offerStatusOptions'=>$selection['options'],
            'currentStatusKey'=>$selection['key'],
            'currentStatusLabel'=>$selection['label'],
        ] + compact('offerRejectionReasons', 'canViewOfferApprovals', 'approvalRows') + [
            // Reuse the operational display rules on the already authorized snapshot.
            // This projection neither unlocks the offer nor authorizes a write action.
            'offerBlocksLocked'=>OfferEditLockService::isLocked($offer),
            'offerEditLockReason'=>OfferEditLockService::reason($offer),
        ];
    }
}
