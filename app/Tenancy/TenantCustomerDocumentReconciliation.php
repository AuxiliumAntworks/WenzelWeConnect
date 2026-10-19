<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Administrative evidence only: this service has no transport or dispatch dependency. */
final class TenantCustomerDocumentReconciliation
{
    private const TABLES=['review'=>'tenant_document_review_notifications','delivery'=>'tenant_document_deliveries'];
    public function __construct(private readonly PDO $pdo) {}

    /** Caller owns the displayed document snapshot. Only authorised administrators see delivery evidence. */
    public function inSnapshot(int $actor,int $tenant,int $document): array
    {
        if (!$this->pdo->inTransaction()) throw new LogicException('Versandbelege benötigen eine Lesemomentaufnahme.');
        $this->authorize($actor,$tenant,$document);$rows=[];
        foreach (self::TABLES as $kind=>$table) {
            $q=$this->pdo->prepare('SELECT id,recipient,subject,payload_sha256,status,reason,created_at,started_at,completed_at,
                (status="uncertain" OR (status="sending" AND started_at<=DATE_SUB(NOW(6),INTERVAL 15 MINUTE))) AS reconcilable
                FROM '.$table.' WHERE tenant_id=? AND document_id=? ORDER BY id DESC');
            $q->execute([$tenant,$document]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $rows[]=['kind'=>$kind]+$row;
        }
        return $rows;
    }

    public function resolve(int $actor,int $tenant,int $document,string $kind,int $id,string $request,string $resolution,string $proof,string $reason,?string $expected=null): array
    {
        $table=self::TABLES[$kind]??throw new InvalidArgumentException('Ungültiger Versandbeleg.');
        $proof=trim($proof);$reason=trim($reason);
        if ($id<1 || !preg_match('/^[a-f0-9]{32}$/D',$request) || !in_array($resolution,['confirmed_sent','confirmed_not_sent'],true)
            || !$this->text($proof,1000) || !$this->text($reason,4000)) throw new InvalidArgumentException('Versandbeleg und Begründung sind erforderlich.');
        $hash=hash('sha256',json_encode([$kind,$id,$resolution,$proof,$reason],JSON_THROW_ON_ERROR));
        if ($this->pdo->inTransaction()) throw new LogicException('Versandklärung benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $this->authorize($actor,$tenant,$document,true);
            $q=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=? AND tenant_id=? AND document_id=? FOR UPDATE');$q->execute([$id,$tenant,$document]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('Versandbeleg nicht verfügbar.');
            if ($expected!==null && (!hash_equals($row['payload_sha256'],$expected) || !hash_equals($row['payload_sha256'],hash('sha256',json_encode([$row['recipient'],$row['subject'],$row['body']],JSON_THROW_ON_ERROR))))) throw new PermissionConflict('Versandbeleg wurde zwischenzeitlich geändert.');
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_delivery_resolutions WHERE (delivery_kind=? AND delivery_id=?) OR (tenant_id=? AND actor_id=? AND request_key=?) FOR UPDATE');$q->execute([$kind,$id,$tenant,$actor,$request]);$previous=$q->fetchAll(PDO::FETCH_ASSOC);
            if ($previous) {
                $old=$previous[0];
                if (count($previous)!==1 || (int)$old['tenant_id']!==$tenant || (int)$old['document_id']!==$document || (int)$old['actor_id']!==$actor
                    || $old['request_key']!==$request || !hash_equals($old['payload_sha256'],$hash)) throw new PermissionConflict('Dieser Versand wurde bereits anders geklärt.');
                $this->pdo->commit();return ['already_applied'=>true,'resolution'=>$resolution];
            }
            $q=$this->pdo->prepare('SELECT id FROM '.$table.' WHERE id=? AND (status="uncertain" OR (status="sending" AND started_at<=DATE_SUB(NOW(6),INTERVAL 15 MINUTE)))');$q->execute([$id]);
            if (!$q->fetchColumn()) throw new PermissionConflict('Nur ungeklärte oder seit mindestens 15 Minuten unbeantwortete Versandversuche können geklärt werden.');
            $q=$this->pdo->prepare('INSERT INTO tenant_document_delivery_resolutions(tenant_id,document_id,delivery_kind,delivery_id,actor_id,request_key,resolution,proof,reason,payload_sha256) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$tenant,$document,$kind,$id,$actor,$request,$resolution,$proof,$reason,$hash]);$resolutionId=CustomerDocumentInsertId::last($this->pdo,'tenant_document_delivery_resolutions');
            $status=$resolution==='confirmed_sent'?'sent':'failed';
            $this->pdo->prepare('UPDATE '.$table.' SET status=?,reason=?,completed_at=NOW(6) WHERE id=?')->execute([$status,'admin_'.$resolution,$id]);
            $metadata=['tenant_id'=>$tenant,'kind'=>$kind,'delivery_id'=>$id,'resolution_id'=>$resolutionId,'resolution'=>$resolution,'previous_status'=>$row['status'],'request'=>$request];
            $this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,comment,metadata_json,created_at) VALUES(?,"delivery_reconciled",?,?,?,NOW())')->execute([$document,$actor,$reason,json_encode($metadata,JSON_THROW_ON_ERROR)]);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.delivery_reconciled","customer_document",?,?,NOW())')->execute([$actor,(string)$document,json_encode($metadata,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['already_applied'=>false,'resolution'=>$resolution];
        } catch (Throwable $error) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $error;}
    }

    private function authorize(int $actor,int $tenant,int $document,bool $lock=false): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Versandklärung nicht freigegeben.');
        (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'documents.delivery.reconcile',$lock);
    }
    private function text(string $value,int $limit): bool
    {
        return $value!=='' && mb_check_encoding($value,'UTF-8') && mb_strlen($value,'UTF-8')<=$limit && !preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value);
    }
}
