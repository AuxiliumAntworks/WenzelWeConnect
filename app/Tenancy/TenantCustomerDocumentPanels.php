<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use Throwable;

/** Connect existing embedded upload controls and document rows to the same authority as the full pages. */
final class TenantCustomerDocumentPanels
{
    public function __construct(private readonly PDO $pdo) {}
    public function data(array $context,int $customer,?int $offer,string $secret): array
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Dokumentbereich benötigt eine eigene Momentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
        try {
            $data=$this->inSnapshot($context,$customer,$offer,$secret);
            $this->pdo->commit();return $data;
        } catch(Throwable $error) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** The caller owns a REPEATABLE READ, READ ONLY snapshot; never commits it. */
    public function inSnapshot(array $context,int $customer,?int $offer,string $secret): array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Eine Lesemomentaufnahme ist erforderlich.');
        TenantCustomerDocumentReadiness::requireReady($this->pdo);
        $actor=$context['actor'];$tenant=$context['tenant'];$access=new TenantCustomerDocumentAccess($this->pdo);
        $access->customer($actor,$tenant,$customer);
        if ($offer!==null) {
            $record=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'view');
            if ((int)$record['customer_id']!==$customer) throw new DomainException('Falscher Angebotskunde.');
        }
        $scope=TenantCustomerDocumentReadFilter::forUser($actor,$tenant);$where=$scope['where'];$params=$scope['params'];
        $where[]='d.customer_id=:panel_customer';$params[':panel_customer']=$customer;
        if ($offer!==null) {$where[]='d.offer_id=:panel_offer';$params[':panel_offer']=$offer;}
        $from=' FROM customer_documents d LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id AND cc.customer_id=d.customer_id LEFT JOIN users u ON u.id=d.created_by WHERE '.implode(' AND ',$where);
        $count=0;
        if ($offer===null) {$q=$this->pdo->prepare('SELECT COUNT(*)'.$from);$q->execute($params);$count=(int)$q->fetchColumn();}
        $q=$this->pdo->prepare('SELECT d.*,cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,u.name created_by_name,(SELECT COUNT(*) FROM customer_document_access_log l WHERE l.document_id=d.id) download_count'.$from.($offer!==null?' ORDER BY d.created_at DESC,d.id DESC':' ORDER BY COALESCE(d.updated_at,d.created_at) DESC,d.id DESC LIMIT 100'));$q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($offer!==null) {
            // Every selected row has this exact tenant/customer/offer. The boundary's
            // download decision depends only on that context and the supported type.
            $count=count($rows);$download=false;
            if ($rows) {try {$access->context($actor,$tenant,$customer,$offer,'documents.download');$download=true;}catch(DomainException) {}}
            foreach($rows as &$row) $row['_can_download']=$download && in_array($row['document_type'],['letter','upload'],true);
            unset($row);
        } else {
            foreach($rows as &$row) {$row['_can_download']=false;try {$access->document($actor,$tenant,(int)$row['id'],'documents.download');$row['_can_download']=true;}catch(DomainException) {}}unset($row);
        }
        $create=false;$upload=false;
        try {$access->context($actor,$tenant,$customer,$offer??0,'documents.edit');$create=true;}catch(DomainException) {}
        try {$access->context($actor,$tenant,$customer,$offer??0,'documents.upload');$upload=true;}catch(DomainException) {}
        $form=$upload?TenantCustomerDocumentForm::sign($context,'upload',0,hash('sha256','upload:'.$tenant),$secret):null;
        return compact('rows','count','create','upload','form');
    }
}
