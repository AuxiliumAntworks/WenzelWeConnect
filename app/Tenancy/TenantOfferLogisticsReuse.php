<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use DomainException;
use PDO;

/**
 * Paket C-II-b (05.11.2026): "Logistik aus anderem Angebot übernehmen" in the tenant offer path. Only between offers
 * of the same tenant: the source needs the offer action logistics.reuse, the target must be editable for the actor,
 * the target customer selectable in the tenant's offers, and every referenced block template or tariff set must be
 * owned by or granted to the tenant (same reference rule as copying an offer). Previous path: no effect.
 */
final class TenantOfferLogisticsReuse
{
    private const TARIFF_KEYS = ['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id'];

    private ?bool $editAction = null;

    private function __construct(private readonly PDO $pdo, private readonly int $actor, private readonly int $tenant) {}

    /** null on the previous path; throws when the offer mode has no usable tenant context. */
    public static function current(): ?self
    {
        if (!LegacyOfferTenantGate::active()) return null;
        $pdo = Database::pdo();
        $context = TenantCustomerRelation::context($pdo);
        if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
        return new self($pdo, (int)$context['actor'], (int)$context['tenant']);
    }

    public function tenant(): int
    {
        return $this->tenant;
    }

    public function source(int $offer): void
    {
        (new TenantOfferAccess($this->pdo))->offer($this->actor, $this->tenant, $offer, 'logistics.reuse');
    }

    public function customer(int $customer): void
    {
        (new TenantOfferAccess($this->pdo))->customer($this->tenant, $customer);
    }

    public function target(int $customer, int $offer): void
    {
        $access = new TenantOfferAccess($this->pdo);
        $access->customer($this->tenant, $customer);
        $access->editable($this->actor, $this->tenant, $offer);
    }

    /**
     * Selectable target offers (same rule as editable(), the lock check runs in the caller): the tenant offer action
     * edit is resolved once per list, the object grant per listed offer (list bounded to 100).
     * @param array<string,mixed> $offer
     */
    public function targetAllowed(array $offer): bool
    {
        if ($this->editAction === null) {
            try { (new TenantOfferAccess($this->pdo))->requireAction($this->actor, $this->tenant, 'edit'); $this->editAction = true; }
            catch (DomainException) { $this->editAction = false; }
        }
        if (!$this->editAction || (int)($offer['tenant_id'] ?? 0) !== $this->tenant || !empty($offer['hidden_at'])) return false;
        if (in_array($offer['approval_status'] ?? '', ['requested','approved'], true)) return false;
        return (new OfferObjectPermission($this->pdo))->permits($this->actor, $this->tenant, (int)$offer['id'], 'action.offers.edit');
    }

    /** @param list<array<string,mixed>> $blocks @param list<array<string,mixed>> $freightRows */
    public function references(array $blocks, array $freightRows): void
    {
        $resources = new TenantOfferResources($this->pdo);
        foreach ($blocks as $block) {
            if (!empty($block['tenant_id']) && (int)$block['tenant_id'] !== $this->tenant) throw new DomainException('Fremde Bausteinzuordnung.');
            if (!empty($block['block_id'])) $resources->require($this->tenant, 'block', (int)$block['block_id']);
            $json = trim((string)($block['data_json'] ?? ''));
            if ($json === '') continue;
            $data = json_decode($json, true);
            if (!is_array($data)) throw new DomainException('Bausteindaten sind beschädigt und können nicht übernommen werden.');
            $this->tariffs($data, $resources);
        }
        foreach ($freightRows as $row) {
            if (!empty($row['tenant_id']) && (int)$row['tenant_id'] !== $this->tenant) throw new DomainException('Fremde Matrixzuordnung.');
            foreach (['tariff_set_id','freight_tariff_set_id','source_tariff_set_id'] as $key) {
                if (!empty($row[$key])) $resources->require($this->tenant, 'tariff', (int)$row[$key]);
            }
        }
    }

    private function tariffs(array $data, TenantOfferResources $resources): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) $this->tariffs($value, $resources);
            elseif (in_array($key, self::TARIFF_KEYS, true) && (int)$value > 0) $resources->require($this->tenant, 'tariff', (int)$value);
        }
    }
}
