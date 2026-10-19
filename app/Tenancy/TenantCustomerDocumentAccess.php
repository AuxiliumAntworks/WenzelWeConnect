<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use LogicException;
use PDO;

/** One live access boundary for offer-bound and independent customer documents. */
final class TenantCustomerDocumentAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public function document(int $actor,int $tenant,int $id,string $action='view',bool $lock=false): array
    {
        if (min($actor,$tenant,$id)<1) throw new DomainException('Dokument nicht verfügbar.');
        if ($lock && !$this->pdo->inTransaction()) throw new LogicException('Dokumentsperre benötigt eine Transaktion.');
        $q=$this->pdo->prepare('SELECT * FROM customer_documents WHERE id=? AND tenant_id=? AND document_type IN ("letter","upload")'.($lock?' FOR UPDATE':''));
        $q->execute([$id,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Dokument nicht verfügbar.');
        $this->context($actor,$tenant,(int)$row['customer_id'],(int)($row['offer_id']??0),$action);
        return $row;
    }

    /** Validate a new target as well as the original record before changing its customer/offer. */
    public function context(int $actor,int $tenant,int $customer,int $offer,string $action='view'): void
    {
        if (min($actor,$tenant,$customer)<1 || $offer<0) throw new DomainException('Dokumentbezug nicht verfügbar.');
        if ($action!=='view' && $action!=='documents.download' && !isset(TenantOfferCustomerDocumentActionCatalog::LABELS[$action])) throw new \InvalidArgumentException('Unbekanntes Dokumentrecht.');
        $this->customer($actor,$tenant,$customer);
        if ($offer>0) {
            $access=new TenantOfferAccess($this->pdo);
            $row=$access->offer($actor,$tenant,$offer,'view');
            $access->offer($actor,$tenant,$offer,'documents.view');
            if ((int)$row['customer_id']!==$customer) throw new DomainException('Angebot gehört nicht zum Dokumentkunden.');
            // Document writes use their own data/action grants. Offer object access remains read-only.
            if (in_array($action,['view','documents.download'],true)) {
                if ($action!=='view') $access->offer($actor,$tenant,$offer,$action);
                return;
            }
        }
        $permission=(new TenantPermissionResolver($this->pdo))->resolve($actor,$tenant,'documents');
        if (!$permission->allows(in_array($action,['view','documents.download'],true)?AccessLevel::Read:AccessLevel::Write)) throw new DomainException('Dokumentbereich nicht freigegeben.');
        if ($action!=='view' && !(new OfferActionPermissionResolver($this->pdo))->resolveDocument($actor,$tenant,'action.offers.'.$action)->permissionGranted) {
            throw new DomainException('Dokumentaktion nicht freigegeben.');
        }
    }

    public function customer(int $actor,int $tenant,int $customer): void
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'customers');
        $q=$this->pdo->prepare('SELECT c.id FROM customers c WHERE c.id=:document_customer AND '.$scope['where']);
        $q->execute([':document_customer'=>$customer]+$scope['params']);
        if (!$q->fetchColumn()) throw new DomainException('Kunde im Mandanten nicht verfügbar.');
    }

    /** Candidate selection is based on object/customer access, not on a recipient's write grants. */
    public function recipient(int $actor,int $tenant,int $document): void
    {
        $q=$this->pdo->prepare('SELECT customer_id,offer_id FROM customer_documents WHERE id=? AND tenant_id=?');
        $q->execute([$document,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Dokument nicht verfügbar.');
        $offer=(int)($row['offer_id']??0);
        if ($offer>0) {
            $offerRow=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'view');
            if ((int)$offerRow['customer_id']!==(int)$row['customer_id']) throw new DomainException('Ungültiger Kundenbezug.');
        } else $this->context($actor,$tenant,(int)$row['customer_id'],0);
    }
}
