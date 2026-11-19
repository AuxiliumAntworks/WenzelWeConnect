<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Services\{OfferContactRoleService,OfferSalesAssignmentService};
use DomainException;
use LogicException;
use PDO;

/**
 * Paket C-II-d, decision D8 (12.11.2026): "Kundenbetreuer übernehmen" in the tenant offer mode. Only offers of the working
 * tenant that the actor may handle with the action "sales_defaults.apply" and that have no active sales assignment.
 * Default contact: legacy owner from the customer master data (as before), further tenants from their customer relation.
 * Contacts must be active sales contacts released for the tenant. Rights are re-checked inside the write transaction.
 */
final class TenantOfferSalesDefaults
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{missing:int,assigned:int,without_default:int} */
    public function apply(int $actor, int $tenant): array
    {
        if ($actor < 1 || $tenant < 1) throw new DomainException('Ungültiger Mandantenkontext.');
        if ($this->pdo->inTransaction()) throw new LogicException('Kundenbetreuer-Übernahme benötigt eine eigene Transaktion.');
        $legacyOwner = TenantLegacyOwner::id($this->pdo) === $tenant;
        if (!$legacyOwner && !DatabaseSchema::hasColumn($this->pdo, 'customer_tenant_relations', 'default_sales_contact_id')) {
            throw new DomainException('Standard-Kundenbetreuer je Mandant sind nicht eingerichtet.');
        }
        $access = new TenantOfferAccess($this->pdo);
        $insert = OfferSalesAssignmentService::insertStatement($this->pdo);
        $this->pdo->beginTransaction();
        try {
            // Current account, tenant access, global Sysadmin and action right in the same transaction as the writes.
            $access->requireAction($actor, $tenant, 'sales_defaults.apply');
            $scope = OfferReadFilter::forAction($actor, $tenant, 'action.offers.sales_defaults.apply', 'sd_');
            $default = $legacyOwner ? 'c.default_sales_contact_id' : 'r.default_sales_contact_id';
            $join = $legacyOwner ? '' : ' LEFT JOIN customer_tenant_relations r ON r.tenant_id=o.tenant_id AND r.customer_id=o.customer_id';
            $rows = $this->pdo->prepare('SELECT o.id offer_id,'.$default.' default_sales_contact_id FROM offers o JOIN customers c ON c.id=o.customer_id'.$join
                .' WHERE '.implode(' AND ', $scope['where'])
                .' AND NOT EXISTS (SELECT 1 FROM offer_contact_assignments oca JOIN wenzel_contacts wc ON wc.id=oca.contact_id AND wc.is_active=1'
                .' WHERE oca.offer_id=o.id AND oca.assignment_role="sales") ORDER BY o.id');
            $rows->execute($scope['params']);
            $rows = $rows->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $result = ['missing'=>count($rows), 'assigned'=>0, 'without_default'=>0];
            $released = [];
            $assignedUsers = DatabaseSchema::hasColumn($this->pdo, 'users', 'wenzel_contact_id')
                ? $this->pdo->prepare("INSERT INTO tenant_offer_assignments(tenant_id,offer_id,user_id) SELECT DISTINCT m.tenant_id,a.offer_id,u.id FROM offer_contact_assignments a JOIN users u ON u.wenzel_contact_id=a.contact_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active' WHERE a.offer_id=? AND a.assignment_role='sales'")
                : null;
            $clearAssigned = $this->pdo->prepare('DELETE FROM tenant_offer_assignments WHERE tenant_id=? AND offer_id=?');
            $audit = $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)');
            foreach ($rows as $row) {
                $offer = (int)$row['offer_id'];
                $contact = (int)($row['default_sales_contact_id'] ?? 0);
                if ($contact > 0 && !array_key_exists($contact, $released)) {
                    try { $access->contact($tenant, $contact); $released[$contact] = OfferContactRoleService::isValid($this->pdo, $contact, 'sales'); }
                    catch (DomainException) { $released[$contact] = false; }
                }
                if ($contact < 1 || !$released[$contact]) { $result['without_default']++; continue; }
                $insert->execute([':offer_id'=>$offer, ':contact_id'=>$contact]);
                if ($insert->rowCount() < 1) continue;
                $result['assigned']++;
                // Same derived visibility rows as the tenant offer writer (read filter "assigned").
                $clearAssigned->execute([$tenant, $offer]);
                $assignedUsers?->execute([$tenant, $offer]);
                $audit->execute([$tenant, $offer, $actor, 'sales_defaults', bin2hex(random_bytes(16)), null, json_encode(['sales_contact_id'=>$contact], JSON_THROW_ON_ERROR)]);
            }
            if (!$this->pdo->inTransaction()) throw new LogicException('Unexpected implicit commit');
            $this->pdo->commit();
            // Per-offer rows above are the atomic audit; the general audit log follows like on the previous path.
            Audit::log('offer.sales_defaults.assigned', $actor, 'offer', 'bulk', $result + ['tenant_id'=>$tenant]);
            return $result;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
