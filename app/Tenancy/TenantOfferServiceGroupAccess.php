<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferEditLockService;
use DomainException;
use PDO;

/** Explicit tenant boundary for the unchanged service-group mutation engine. */
final class TenantOfferServiceGroupAccess
{
    public function __construct(private readonly PDO $pdo, private readonly int $tenant)
    {
        if (!OfferReadMode::enabled() || $tenant < 1) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
    }

    public function authorize(int $actor, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $this->tenant, $id, 'edit', true);
        // Preserve the operational group lock rule; do not add an approval-status lock.
        if (OfferEditLockService::isLocked($offer)) {
            throw new DomainException('Das Angebot ist für die Bearbeitung gesperrt.');
        }
        return $offer;
    }

    public function validateCreated(array $offer, array $before, array $after): void
    {
        $known = array_fill_keys(array_column($before, 'id'), true);
        $created = array_filter($after, static fn(array $row): bool => !isset($known[$row['id']]));
        if (!$created) { return; }
        $company = (int)($offer['offer_company_id'] ?? 0);
        if ($company > 0) { (new TenantOfferResources($this->pdo))->require($this->tenant, 'company', $company); }
        // Global catalog permission does not grant embedded tariff/zone/instance references.
        // Validate newly materialized content only. Existing historical content is retained;
        // its IDs remain available as local targets without reinterpreting its old data.
        $rows = array_map(static fn(array $row): array => isset($known[$row['id']])
            ? ['id'=>$row['id'], 'data_json'=>'{}'] : $row, $after);
        (new TenantOfferCalculationAccess($this->pdo))->validate($this->tenant, [
            'offer'=>$offer, 'offer_block_instances'=>$rows,
        ]);
    }
}
