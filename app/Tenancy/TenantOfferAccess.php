<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;
use App\Services\OfferEditLockService;

/** Explicit actor/tenant/action at every service boundary, including background callers. */
final class TenantOfferAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public function requireAction(int $actor, int $tenant, string $action): void
    {
        (new TenantAccess($this->pdo))->requireForUser($actor, $tenant);
        $s=$this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');
        $s->execute([$tenant]);
        if((int)$s->fetchColumn()!==1 || !(new OfferActionPermissionResolver($this->pdo))->resolve($actor,$tenant,'action.offers.'.$action)->permissionGranted) {
            throw new DomainException('Diese Angebotsaktion ist im gewählten Mandanten nicht freigegeben.');
        }
    }

    public function offer(int $actor, int $tenant, int $id, string $action, bool $lock=false): array
    {
        $this->requireAction($actor,$tenant,$action);
        if($lock && !$this->pdo->inTransaction())throw new \LogicException('Offer lock requires transaction');
        if(!(new OfferObjectPermission($this->pdo))->permits($actor,$tenant,$id,'action.offers.'.$action)) {
            throw new DomainException('Angebot für diese Aktion nicht verfügbar.');
        }
        $s=$this->pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=?'.($action==='view'?'':' AND hidden_at IS NULL').($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$id]);$offer=$s->fetch(PDO::FETCH_ASSOC);
        if(!$offer)throw new DomainException('Angebot nicht verfügbar.');
        if ($action === 'view' && !empty($offer['hidden_at'])) {
            if (!(new OfferObjectPermission($this->pdo))->permits($actor,$tenant,$id,'action.offers.trash.view')) {
                throw new DomainException('Angebot im Papierkorb nicht verfügbar.');
            }
        }
        return $offer;
    }

    public function editable(int $actor,int $tenant,int $id,bool $lock=false): array
    {
        $offer=$this->offer($actor,$tenant,$id,'edit',$lock);
        if(OfferEditLockService::isLocked($offer) || in_array($offer['approval_status']??'', ['requested','approved'],true)) {
            throw new DomainException('Angebot ist durch Versand, Status oder Freigabe gesperrt.');
        }
        return $offer;
    }

    public function customer(int $tenant,int $customer): array
    {
        $s=$this->pdo->prepare("SELECT cr.*,c.id AS customer_id FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=? WHERE c.id=? AND COALESCE(cr.status,'active') NOT IN ('archived','blocked')");
        $s->execute([$tenant,$customer]);$relation=$s->fetch(PDO::FETCH_ASSOC);
        if(!$relation)throw new DomainException('Kunde ist nicht vorhanden oder für diesen Mandanten gesperrt.');
        return $relation;
    }

    public function contact(int $tenant,int $contact): void
    {
        $s=$this->pdo->prepare('SELECT wc.id FROM tenant_internal_contacts tc JOIN wenzel_contacts wc ON wc.id=tc.contact_id AND wc.is_active=1 WHERE tc.tenant_id=? AND tc.contact_id=?');
        $s->execute([$tenant,$contact]);
        if(!$s->fetchColumn())throw new DomainException('Interner Kontakt ist für diesen Mandanten nicht freigegeben.');
    }

    /** Resolve child ownership, never treat a block/document ID as an offer ID. */
    public function child(int $actor,int $tenant,int $offer,string $kind,int $id,string $action): array
    {
        $this->offer($actor,$tenant,$offer,$action);
        $table=match($kind){'block'=>'offer_block_instances','item'=>'offer_items','freight'=>'offer_freight_tariff_lines',default=>throw new \InvalidArgumentException('Unbekannter Angebotsbestandteil.')};
        $s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=? AND offer_id=?');$s->execute([$id,$offer]);
        $row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Bestandteil gehört nicht zum freigegebenen Angebot.');
        if($kind==='freight' && !empty($row['block_instance_id']))$this->child($actor,$tenant,$offer,'block',(int)$row['block_instance_id'],$action);
        return $row;
    }

    public function sameTenantSource(int $actor,int $tenant,int $source,string $action): array
    {
        $offer=$this->offer($actor,$tenant,$source,$action);
        $this->customer($tenant,(int)$offer['customer_id']);
        foreach(['version_root_id','source_offer_id'] as $field) {
            $id=(int)($offer[$field]??0);
            if($id>0 && $id!==$source) {
                $s=$this->pdo->prepare('SELECT id FROM offers WHERE id=? AND tenant_id=?');$s->execute([$id,$tenant]);
                if(!$s->fetchColumn())throw new DomainException('Versionsbezug überschreitet die Mandantengrenze.');
            }
        }
        return $offer;
    }
}
