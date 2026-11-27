<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\DatabaseSchema;
use App\Services\{CustomerDocumentService,CustomerDocumentContactService,OfferCompanyService};
use DomainException;
use PDO;
use Throwable;

/** Data for the unchanged deployed forms. No write or schema maintenance during page reads. */
final class TenantCustomerDocumentPages
{
    public function __construct(private readonly PDO $pdo) {}
    public function edit(array $context,int $id,array $query,string $secret,array $posted=[],array $errors=[],string $requiredAction='documents.edit'): array
    {
        $pdo=$this->pdo;$actor=$context['actor'];$tenant=$context['tenant'];
        if ($pdo->inTransaction()) throw new \LogicException('Dokumentformular benötigt eine eigene Momentaufnahme.');
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
        try {
            CustomerDocumentService::requireDocumentVersionsReady($pdo);
            $access=new TenantCustomerDocumentAccess($pdo);
            if ($id>0) {
                $raw=$access->document($actor,$tenant,$id,$requiredAction);
                if ($raw['document_type']!=='letter') throw new DomainException('Kein Anschreiben.');
                $document=CustomerDocumentService::document($pdo,$id);
                $captured=(new TenantCustomerDocumentState($pdo))->capture($tenant,(int)($raw['offer_id']??0),$id,false);
                $expected=TenantCustomerDocumentState::version($captured);
            } else {
                $this->newAction($actor,$tenant,'documents.edit');
                $customer=TenantCustomerDocumentRequest::id($query['customer_id']??0,true);
                $contact=TenantCustomerDocumentRequest::id($query['customer_contact_id']??0,true);
                if ($contact) {
                    $q=$pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=?');$q->execute([$contact]);$contactCustomer=(int)$q->fetchColumn();
                    if (!$contactCustomer || ($customer && $customer!==$contactCustomer)) $contact=0;else $customer=$contactCustomer;
                }
                if ($customer) $access->customer($actor,$tenant,$customer);
                $companies=(new TenantOfferResources($pdo))->filter($tenant,'company',OfferCompanyService::all($pdo,true));
                $company=0;foreach ($companies as $item) if (!empty($item['is_default'])) {$company=(int)$item['id'];break;}
                $document=['id'=>0,'customer_id'=>$customer,'customer_contact_id'=>$contact,'offer_id'=>0,'offer_company_id'=>$company,'document_type'=>'letter','title'=>'','subject'=>'','body_html'=>'<p>{customer_briefanrede}</p><p><br></p>','document_date'=>date('Y-m-d'),'status'=>'draft','document_number'=>''];
                $expected=hash('sha256','new-document:'.$tenant);
            }
            $documentResponsibleReady=CustomerDocumentContactService::ready($pdo);
            $documentDateReady=DatabaseSchema::cachedHasColumn($pdo,'customer_documents','document_date');$documentVersionsReady=true;
            $storedResponsibleId=(int)($document['responsible_user_id']??0)?:null;$responsibleOriginal=(string)($document['responsible_user_id']??'');
            $documentCanEdit=true;
            if ($id && $requiredAction!=='documents.edit') {try {$access->document($actor,$tenant,$id,'documents.edit');}catch(DomainException){$documentCanEdit=false;}}
            $documentEditForm=$documentCanEdit?TenantCustomerDocumentForm::sign($context,'edit',$id,$expected,$secret):null;
            // Recover submitted values on validation/conflict without changing the recorded original version.
            foreach (['title','subject','body_html','document_date','responsible_user_id'] as $key) if (isset($posted[$key]) && is_string($posted[$key])) $document[$key]=$posted[$key];
            foreach (['customer_id','customer_contact_id','offer_id'] as $key) if (isset($posted[$key]) && is_string($posted[$key]) && preg_match('/^[0-9]*$/D',$posted[$key])) $document[$key]=(int)$posted[$key];
            if (!$id && isset($posted['offer_company_id']) && is_string($posted['offer_company_id'])) $document['offer_company_id']=(int)$posted['offer_company_id'];
            if (!array_key_exists('document_date',$posted) && empty($document['document_date']) && !empty($document['created_at'])) $document['document_date']=date('Y-m-d',strtotime($document['created_at']));
            $offerCompanies=(new TenantOfferResources($pdo))->filter($tenant,'company',OfferCompanyService::all($pdo,true));
            $selectedOfferCompanyId=(int)($document['offer_company_id']??0);
            if ($id && $selectedOfferCompanyId && !in_array($selectedOfferCompanyId,array_map('intval',array_column($offerCompanies,'id')),true)) {
                $company=OfferCompanyService::find($pdo,$selectedOfferCompanyId);if ($company) $offerCompanies[]=$company;
            }
            $responsibleUsers=$documentResponsibleReady?CustomerDocumentContactService::choices($pdo,$storedResponsibleId):[];
            if ($posted && (int)($document['responsible_user_id']??0)>0 && !in_array((int)$document['responsible_user_id'],array_map('intval',array_column($responsibleUsers,'id')),true)) {
                $responsibleUsers[]=['id'=>(int)$document['responsible_user_id'],'name'=>'Benutzer #'.(int)$document['responsible_user_id'].' – nicht mehr zulässig','email'=>'','status'=>'active'];
            }
            $selectedCustomer=null;$selectedContact=null;$selectedOffer=null;$uploads=[];$selectedAttachmentIds=[];
            $customer=(int)$document['customer_id'];
            $customerAllowed=false;
            if ($customer) {try {$access->customer($actor,$tenant,$customer);$customerAllowed=true;}catch(DomainException $error){if (!$posted) throw $error;}}
            if ($customerAllowed) {
                $q=$pdo->prepare('SELECT id,name,main_customer_number,zip,city FROM customers WHERE id=?');$q->execute([$customer]);$selectedCustomer=$q->fetch(PDO::FETCH_ASSOC)?:null;
                if ((int)$document['customer_contact_id']>0) {
                    $q=$pdo->prepare('SELECT cc.*,c.name customer_name FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=? AND cc.customer_id=?');$q->execute([(int)$document['customer_contact_id'],$customer]);$selectedContact=$q->fetch(PDO::FETCH_ASSOC)?:null;
                }
                if ((int)$document['offer_id']>0) {
                    try {$selectedOffer=(new TenantOfferAccess($pdo))->offer($actor,$tenant,(int)$document['offer_id'],'view');if ((int)$selectedOffer['customer_id']!==$customer) $selectedOffer=null;}
                    catch (DomainException) {$selectedOffer=null;}
                }
                $q=$pdo->prepare('SELECT * FROM customer_documents WHERE tenant_id=? AND customer_id=? AND document_type="upload" ORDER BY created_at DESC');$q->execute([$tenant,$customer]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $upload) {try {$access->document($actor,$tenant,(int)$upload['id']);$uploads[]=$upload;}catch (DomainException) {}}
            }
            if ($id) $selectedAttachmentIds=array_map(static fn(array $row):int=>(int)$row['id'],CustomerDocumentService::attachmentRows($pdo,$id));
            if ($posted) $selectedAttachmentIds=is_array($posted['attachment_ids']??null)?array_map('intval',array_filter($posted['attachment_ids'],'is_scalar')):[];
            // Retain submitted selections without looking up data the actor can no longer read.
            // These placeholders grant no access; the write path validates every destination again.
            if ($posted) {
                if ($customer && !$selectedCustomer) $selectedCustomer=['id'=>$customer,'name'=>'Kunde #'.$customer.' – nicht mehr zulässig'];
                if ((int)$document['customer_contact_id'] && !$selectedContact) $selectedContact=['id'=>(int)$document['customer_contact_id'],'first_name'=>'Ansprechpartner #'.(int)$document['customer_contact_id'].' – nicht mehr zulässig','customer_id'=>$customer];
                if ((int)$document['offer_id'] && !$selectedOffer) $selectedOffer=['id'=>(int)$document['offer_id'],'title'=>'Angebot #'.(int)$document['offer_id'].' – nicht mehr zulässig','customer_id'=>$customer];
                $available=array_map('intval',array_column($uploads,'id'));
                foreach (array_unique($selectedAttachmentIds) as $attachment) if ($attachment>0 && !in_array($attachment,$available,true)) $uploads[]=['id'=>$attachment,'original_name'=>'Anlage #'.$attachment.' – nicht mehr verfügbar','title'=>''];
            }
            $versions=$id?CustomerDocumentService::versionRows($pdo,$id):[];$documentRestoreForm=null;$documentCanDownload=false;
            if ($id) {try {$access->document($actor,$tenant,$id,'documents.download');$documentCanDownload=true;}catch (DomainException) {}}
            $documentCanSendInternal=false;
            // Nutzerentscheidung 26.11.2026: interner Versand mit Anhang benötigt zusätzlich das Download-Recht.
            if ($id && $documentCanDownload) {try {$access->document($actor,$tenant,$id,'documents.send.internal');$documentCanSendInternal=true;}catch (DomainException) {}}
            if ($id) {
                try {$access->document($actor,$tenant,$id,'documents.version.restore');$documentRestoreForm=TenantOfferCustomerDocumentForm::sign($actor,$tenant,(int)($raw['offer_id']??0),$id,'restore_version',$context['workspace'],$expected,$secret);}catch (DomainException) {}
            }
            $pdo->commit();
            return compact('document','errors','offerCompanies','documentResponsibleReady','documentDateReady','documentVersionsReady','responsibleOriginal','responsibleUsers','selectedCustomer','selectedContact','selectedOffer','uploads','selectedAttachmentIds','versions','documentEditForm','documentRestoreForm','documentCanDownload','documentCanEdit','documentCanSendInternal')+['tenantId'=>$tenant,'documentWorkspace'=>$context['workspace']];
        } catch (Throwable $error) {if ($pdo->inTransaction()) $pdo->rollBack();throw $error;}
    }

    public function index(array $context,array $query,string $secret): array
    {
        $pdo=$this->pdo;$actor=$context['actor'];$tenant=$context['tenant'];
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
        try {
            CustomerDocumentService::requireReady($pdo);$ready=true;
            $customerId=TenantCustomerDocumentRequest::id($query['customer_id']??0,true);$offerCompanyId=TenantCustomerDocumentRequest::id($query['offer_company_id']??0,true);
            $q=is_string($query['q']??null)?trim($query['q']):'';$status=is_string($query['status']??null)?trim($query['status']):'';
            $scope=TenantCustomerDocumentReadFilter::forUser($actor,$tenant);$where=$scope['where'];$params=$scope['params'];
            if ($q!=='') {$parts=[];foreach (['d.document_number','d.title','d.subject','c.name','oc.name'] as $index=>$column) {$parts[]=$column.' LIKE :q_'.$index;$params[':q_'.$index]='%'.$q.'%';}$where[]='('.implode(' OR ',$parts).')';}
            if ($status!=='') {$where[]='d.status=:status';$params[':status']=$status;}
            if ($customerId) {$where[]='d.customer_id=:customer_id';$params[':customer_id']=$customerId;}
            if ($offerCompanyId) {$where[]='d.offer_company_id=:company_id';$params[':company_id']=$offerCompanyId;}
            $stmt=$pdo->prepare('SELECT d.*,c.name customer_name,cc.first_name contact_first_name,cc.last_name contact_last_name,u.name created_by_name,oc.name offer_company_name,(SELECT COUNT(*) FROM customer_document_access_log l WHERE l.document_id=d.id) download_count FROM customer_documents d JOIN customers c ON c.id=d.customer_id LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id AND cc.customer_id=d.customer_id LEFT JOIN users u ON u.id=d.created_by LEFT JOIN offer_companies oc ON oc.id=d.offer_company_id WHERE '.implode(' AND ',$where).' ORDER BY d.created_at DESC,d.id DESC LIMIT 500');$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            $selectedCustomer=null;
            if ($customerId) {(new TenantCustomerDocumentAccess($pdo))->customer($actor,$tenant,$customerId);$stmt=$pdo->prepare('SELECT id,name,main_customer_number,zip,city FROM customers WHERE id=?');$stmt->execute([$customerId]);$selectedCustomer=$stmt->fetch(PDO::FETCH_ASSOC)?:null;}
            $offerCompanies=(new TenantOfferResources($pdo))->filter($tenant,'company',OfferCompanyService::all($pdo,false));
            $canCreateDocument=false;$canUploadDocument=false;
            try {$this->newAction($actor,$tenant,'documents.edit');$canCreateDocument=true;}catch (DomainException) {}
            try {$this->newAction($actor,$tenant,'documents.upload');$canUploadDocument=true;}catch (DomainException) {}
            $documentUploadForm=$canUploadDocument?TenantCustomerDocumentForm::sign($context,'upload',0,hash('sha256','upload:'.$tenant),$secret):null;
            $pdo->commit();return compact('ready','rows','customerId','offerCompanyId','q','status','selectedCustomer','offerCompanies','canCreateDocument','canUploadDocument','documentUploadForm')+['tenantId'=>$tenant,'documentWorkspace'=>$context['workspace']];
        } catch (Throwable $error) {if ($pdo->inTransaction()) $pdo->rollBack();throw $error;}
    }

    public function newAction(int $actor,int $tenant,string $action): void
    {
        (new TenantAccess($this->pdo))->requireForUser($actor,$tenant);
        $r=new OfferActionPermissionResolver($this->pdo);
        if (!$r->resolveDocument($actor,$tenant,'action.offers.'.$action)->permissionGranted) throw new DomainException('Dokumentaktion nicht verfügbar.');
    }
}
