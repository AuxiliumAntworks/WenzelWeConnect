<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;
use App\Auth\Auth;
use App\Services\CustomerDocumentService;
use DomainException;
use PDO;
use Throwable;

/** The existing WeMail attachment import is a customer-document upload, with the same tenant/action boundary. */
final class TenantCustomerDocumentMailImport
{
    public function __construct(private readonly PDO $pdo) {}
    public function form(array $mail,string $message): array
    {
        TenantCustomerDocumentReadiness::requireReady($this->pdo);$context=TenantCustomerRelation::documentContext($this->pdo);
        if($context['actor']!==(int)$mail['user_id']) throw new DomainException('Ungültiger Mailbenutzer.');
        (new TenantCustomerDocumentPages($this->pdo))->newAction($context['actor'],$context['tenant'],'documents.upload');
        $secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        return TenantCustomerDocumentForm::sign($context,'upload',0,hash('sha256','mail-import:'.$context['tenant']),$secret,['mail_source'=>$this->source($mail,$message)]);
    }
    public function context(array $mail,string $message,int $customer,array $input,array &$session): array
    {
        TenantCustomerDocumentReadiness::requireReady($this->pdo);
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Dokumentimport im Ansichtswechsel gesperrt.');
        $actor=(int)$mail['user_id'];
        if(!array_key_exists('context',$input)&&!array_key_exists('signature',$input)) $form=(new TenantCustomerDocumentLegacyForm($this->pdo))->context($actor,0,$input,$session);
        else {
            $form=TenantCustomerDocumentForm::verify($actor,'upload',(string)($session['tenant_permission_form_key']??''),$input);
            if(!is_string($form['extra']['mail_source']??null)||!hash_equals($form['extra']['mail_source'],$this->source($mail,$message)))throw new DomainException('Mailquelle wurde geändert.');
        }
        $context=TenantCustomerRelation::documentContext($this->pdo,$form['tenant'],$form['workspace']);
        (new TenantCustomerDocumentAccess($this->pdo))->context($actor,$context['tenant'],$customer,0,'documents.upload');
        return $context+['request'=>$form['request']];
    }
    public function store(array $context,int $customer,int $index,array $file): int
    {
        $actor=$context['actor'];$tenant=$context['tenant'];
        if(!TenantCustomerDocumentMode::enabled()||!TenantWorkspace::enabled())throw new DomainException('Dokumentimport nicht freigegeben.');
        if(!preg_match('/^[a-f0-9]{32}$/D',$context['request']??'')||$index<0)throw new DomainException('Ungültiger Importauftrag.');
        foreach(['name','mime','binary'] as $key)if(!is_string($file[$key]??null))throw new \InvalidArgumentException('Ungültiger Mailanhang.');
        $request=substr(hash('sha256',$context['request'].':'.$index),0,32);
        $hash=hash('sha256',json_encode([$customer,$file['name'],$file['mime'],hash('sha256',$file['binary'])],JSON_THROW_ON_ERROR));
        if($this->pdo->inTransaction())throw new \LogicException('Dokumentimport benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();$path=null;$committing=false;
        try {
            $access=new TenantCustomerDocumentAccess($this->pdo);$access->context($actor,$tenant,$customer,0,'documents.upload');
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_operations WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$actor,$request]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if($old){if($old['action_code']!=='mail_attachment'||!hash_equals($old['payload_sha256'],$hash))throw new PermissionConflict('Importauftrag wurde bereits anders verwendet.');$access->document($actor,$tenant,(int)$old['document_id'],'documents.upload');$this->pdo->commit();return (int)$old['document_id'];}
            $this->pdo->prepare('INSERT INTO tenant_document_operations(tenant_id,actor_id,request_key,action_code,payload_sha256) VALUES(?,?,?,"mail_attachment",?)')->execute([$tenant,$actor,$request,$hash]);$op=CustomerDocumentInsertId::last($this->pdo,'tenant_document_operations');
            $id=CustomerDocumentService::storeExternalBytes($this->pdo,$customer,$file['name'],$file['mime'],$file['binary'],$actor,$tenant);
            $q=$this->pdo->prepare('SELECT storage_path FROM customer_documents WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);$path=CustomerDocumentService::storageRoot().'/'.$q->fetchColumn();
            $this->pdo->prepare('UPDATE tenant_document_operations SET document_id=? WHERE id=?')->execute([$id,$op]);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.mail_attachment_imported","customer_document",?,?,NOW())')->execute([$actor,(string)$id,json_encode(['tenant_id'=>$tenant,'operation_id'=>$op],JSON_THROW_ON_ERROR)]);
            $committing=true;$this->pdo->commit();return $id;
        }catch(Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();if(!$committing&&$path!==null&&is_file($path))@unlink($path);if($error instanceof \PDOException)throw new \RuntimeException('Der Mailanhang konnte nicht gespeichert werden.',0,$error);throw $error;}
    }
    private function source(array $context,string $message): string
    {
        return hash('sha256',json_encode([(int)$context['selection']['connection_id'],(int)$context['selection']['mailbox_id'],(string)$context['selection']['folder_id'],$message],JSON_THROW_ON_ERROR));
    }
}
