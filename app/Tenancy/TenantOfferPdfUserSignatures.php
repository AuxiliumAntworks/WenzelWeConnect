<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Capture only linked, active users with active access to this tenant, inside the caller's snapshot. */
final class TenantOfferPdfUserSignatures
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant,array $contactIds): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Signature capture requires snapshot transaction');
        if($tenant<1)throw new \InvalidArgumentException('Ungültiger Mandant.');
        $ids=array_values(array_unique(array_map('intval',$contactIds)));
        if(!$ids)return [];
        if(min($ids)<1)throw new \InvalidArgumentException('Ungültiger Signaturkontakt.');
        $query=$this->pdo->prepare('SELECT u.id,u.wenzel_contact_id,u.signature_text FROM users u
            JOIN user_tenant_memberships m ON m.user_id=u.id JOIN app_tenants t ON t.id=m.tenant_id
            JOIN tenant_internal_contacts c ON c.contact_id=u.wenzel_contact_id AND c.tenant_id=t.id
            WHERE t.id=? AND '.TenantAccess::ACTIVE_MEMBERSHIP_SQL.' AND u.wenzel_contact_id IN ('.implode(',',array_fill(0,count($ids),'?')).")
            AND u.signature_text IS NOT NULL AND TRIM(u.signature_text)<>'' ORDER BY u.name,u.id");
        $query->execute([$tenant,...$ids]);$result=array_fill_keys($ids,null);
        foreach($query->fetchAll(PDO::FETCH_ASSOC) as $user){
            $contact=(int)$user['wenzel_contact_id'];
            if($result[$contact]!==null)continue;
            $result[$contact]=['user_id'=>(int)$user['id'],'tenant_id'=>$tenant,'contact_id'=>$contact,'text'=>(string)$user['signature_text']];
        }
        return $result;
    }
}
