<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferContactAssignmentService;
use App\Services\OfferPublicPortalService;
use DomainException;
use PDO;

/** Read-only bearer capture for the unchanged Wenzel customer portal view. */
final class TenantOfferPublicPortal
{
    public function __construct(private readonly PDO $pdo) {}

    public function page(string|TenantOfferLinkGrant $token, array $query, string $host): array
    {
        if ($this->pdo->inTransaction()) { throw new \LogicException('Portal owns its read-only capture.'); }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            // The current public release permits Wenzel only. No session tenant or Sysadmin bypass.
            $offer = TenantPublicOfferAccess::offer($this->pdo, $token, $host);
            $tenant = (int)$offer['tenant_id'];
            $s = $this->pdo->prepare('SELECT c.email AS customer_email,c.phone AS customer_phone,c.main_customer_number,
                cc.id AS resolved_customer_contact_id,cc.salutation AS contact_salutation,cc.title AS contact_title,
                cc.first_name AS contact_first_name,cc.last_name AS contact_last_name,cc.position AS contact_position,
                cc.department AS contact_department,cc.email AS contact_email,cc.phone AS contact_phone,cc.mobile AS contact_mobile
                FROM offers o JOIN customers c ON c.id=o.customer_id
                LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id AND cc.customer_id=o.customer_id
                WHERE o.id=? AND o.tenant_id=?');
            $s->execute([(int)$offer['id'], $tenant]);
            $parties = $s->fetch(PDO::FETCH_ASSOC);
            if (!$parties || (!empty($offer['customer_contact_id']) && empty($parties['resolved_customer_contact_id']))) {
                throw new DomainException('Kundenkontakt gehört nicht zum Angebotskunden.');
            }
            $offer += $parties;
            $contacts = [];
            foreach (['processor','sales'] as $role) {
                $contact = OfferContactAssignmentService::visibleContactByRole((int)$offer['id'], $role, $this->pdo);
                if ($contact) {
                    try { (new TenantOfferAccess($this->pdo))->contact($tenant, (int)$contact['id']); }
                    catch (DomainException) { $contact = null; }
                }
                $contacts[$role] = $contact;
            }
            $query = array_intersect_key($query, ['done'=>true,'error'=>true]);
            $query = array_filter($query, 'is_string');
            $data = OfferPublicPortalService::pageData($this->pdo, $offer, $query, $contacts)
                + ['token'=>$token, 'portalNoindexNofollow'=>true];
            $this->pdo->commit();
            return $data;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }
}
