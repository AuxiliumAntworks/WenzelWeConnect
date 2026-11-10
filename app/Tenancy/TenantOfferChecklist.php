<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferBlockReadinessService;
use App\Services\OfferContactAssignmentService;
use App\Services\OfferStructureLayout;
use App\Services\OfferValidationService;
use App\Services\OfferValidationSnapshot;
use DomainException;
use PDO;

/** Existing checklist contract within the caller's authorized, consistent read transaction. */
final class TenantOfferChecklist
{
    public function __construct(private readonly PDO $pdo) {}

    /** Read data only: candidate links do not grant permission to add or edit blocks. */
    public function data(int $actor, int $tenant, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Offer checklist requires a snapshot transaction.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        $company = (int)($offer['offer_company_id'] ?? 0);
        if ($company > 0) { (new TenantOfferResources($this->pdo))->require($tenant, 'company', $company); }
        $contact = (int)($offer['customer_contact_id'] ?? 0);
        if ($contact > 0) {
            $query = $this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');
            $query->execute([$contact, (int)$offer['customer_id']]);
            if (!$query->fetchColumn()) { throw new DomainException('Der Hauptansprechpartner gehört nicht zum Unternehmen des Angebots. Bitte die Zuordnung prüfen.'); }
        }
        $ready = OfferBlockReadinessService::blocks($this->pdo);
        $rules = $ready ? (new TenantOfferStructureRules($this->pdo))->capture($tenant) : [];
        // Library blocks, groups and rules are confirmed global catalogs. Fuel uses the same
        // library-first/saved-instance fallback as before, without requiring new catalog grants.
        // The checklist counts saved freight lines only; it never hydrates tariff or zone prices.
        $snapshot = OfferValidationSnapshot::capture($this->pdo, $id, new OfferStructureLayout($rules),
            $ready ? $this->visibleContacts($tenant, $id) : 0,
            $ready && OfferValidationService::fuelSurchargeAvailable($this->pdo, $id),
            TenantOfferNumberingSettings::contactOptional($this->pdo, $tenant));
        $check = OfferValidationService::checklist($id, $snapshot);
        $issueGroupCandidates = [];
        $catalog = new TenantOfferBlockCatalog($this->pdo);
        foreach ((array)($check['issues'] ?? []) as $issue) {
            $group = (string)($issue['group_code'] ?? '');
            if (($issue['action_type'] ?? '') === 'load_group' && $group !== '' && !isset($issueGroupCandidates[$group])) {
                $issueGroupCandidates[$group] = $catalog->candidates($actor, $tenant, $id, $group);
            }
        }
        return compact('check', 'issueGroupCandidates');
    }

    private function visibleContacts(int $tenant, int $offer): int
    {
        if (!DatabaseSchema::cachedTableExists($this->pdo, 'offer_contact_assignments')) { return 0; }
        $visible = OfferContactAssignmentService::visibleSql($this->pdo, 'a');
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM offer_contact_assignments a
            JOIN wenzel_contacts c ON c.id=a.contact_id AND c.is_active=1
            WHERE a.offer_id=? AND '.$visible.'=1 AND EXISTS (
                SELECT 1 FROM tenant_internal_contacts tc WHERE tc.tenant_id=? AND tc.contact_id=c.id
            )');
        $query->execute([$offer, $tenant]);
        return (int)$query->fetchColumn();
    }
}
