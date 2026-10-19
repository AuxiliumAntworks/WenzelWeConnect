<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;
use App\Services\CustomerDocumentService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** One file per transaction preserves the existing partial-success batch workflow. */
final class TenantCustomerDocumentUpload
{
    public function __construct(private readonly PDO $pdo) {}
    public function store(int $actor,int $tenant,int $customer,int $contact,int $offer,string $request,array $file): int
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandanten-Upload nicht freigegeben.');
        if (!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new DomainException('Ungültiger Uploadauftrag.');
        $tmp=$file['tmp_name']??null;
        if (!is_string($tmp) || !is_uploaded_file($tmp)) throw new DomainException('Ungültige Upload-Datei.');
        $hash=hash('sha256',json_encode([$customer,$contact,$offer,$file['name']??null,hash_file('sha256',$tmp)],JSON_THROW_ON_ERROR));
        if ($this->pdo->inTransaction()) throw new LogicException('Upload benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();$path=null;$committing=false;
        try {
            (new TenantCustomerDocumentAccess($this->pdo))->context($actor,$tenant,$customer,$offer,'documents.upload');
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_operations WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$actor,$request]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if ($old['action_code']!=='upload' || !hash_equals($old['payload_sha256'],$hash) || !(int)$old['document_id']) throw new PermissionConflict('Uploadauftrag bereits anders verwendet.');
                (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,(int)$old['document_id'],'documents.upload');
                $this->pdo->commit();return (int)$old['document_id'];
            }
            $q=$this->pdo->prepare('INSERT INTO tenant_document_operations(tenant_id,actor_id,request_key,action_code,payload_sha256) VALUES(?,?,?,"upload",?)');$q->execute([$tenant,$actor,$request,$hash]);$operation=CustomerDocumentInsertId::last($this->pdo,'tenant_document_operations');
            $id=CustomerDocumentService::storeUpload($this->pdo,$customer,$contact?:null,$offer?:null,$file,$actor,$tenant);
            $q=$this->pdo->prepare('SELECT storage_path FROM customer_documents WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);$path=CustomerDocumentService::storageRoot().'/'.$q->fetchColumn();
            $this->pdo->prepare('UPDATE tenant_document_operations SET document_id=? WHERE id=?')->execute([$id,$operation]);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.upload","customer_document",?,?,NOW())')->execute([$actor,(string)$id,json_encode(['tenant_id'=>$tenant,'request'=>$request],JSON_THROW_ON_ERROR)]);
            $committing=true;$this->pdo->commit();return $id;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if (!$committing && $path!==null && is_file($path)) @unlink($path);
            throw $error;
        }
    }
}
