<?php
declare(strict_types=1);

namespace App\Tenancy;

use PDO;

/** All active internal contacts in the existing tenant scope; selection grants no decision rights. */
final class TenantOfferApprovalContacts
{
    public function __construct(private readonly PDO $pdo) {}

    public function forOffer(int $actor, int $tenant, int $offer): array
    {
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($actor, $tenant, $offer, 'view');
        $access->offer($actor, $tenant, $offer, 'approval.view');
        $query = $this->pdo->prepare('SELECT wc.*, COALESCE(ca.name,d.name,"Allgemein") AS area_name, cr.name AS role_name
            FROM wenzel_contacts wc
            JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id AND tc.tenant_id=:tenant
            LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
            LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id
            LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id
            WHERE wc.is_active=1
            ORDER BY COALESCE(ca.sort_order,d.sort_order,999), COALESCE(ca.name,d.name,"Allgemein"), COALESCE(cr.sort_order,999), wc.name,wc.id');
        $query->execute(['tenant'=>$tenant]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
