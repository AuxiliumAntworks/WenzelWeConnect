<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Read-only preflight. This never grants approval or changes the tender workflow. */
final class TenantTenderApprovalReadiness
{
    public function __construct(private PDO $pdo,private string $documentRoot) {}
    public function inspect(int $actor,int $tenant,int $tender): array
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            $documents=new TenantTenderDocuments($this->pdo,$this->documentRoot);
            $row=$documents->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare("SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=? AND (r.status_code IS NULL OR r.status_code NOT IN ('accepted','cancelled','withdrawn') OR (r.status_code='accepted' AND (r.accepted_by IS NULL OR r.accepted_at IS NULL OR NOT EXISTS(SELECT 1 FROM tender_price_request_messages m WHERE m.id=r.accepted_message_id AND m.request_id=r.id AND m.sender_user_id=r.assigned_user_id AND m.is_result=1))) OR NOT EXISTS(SELECT 1 FROM tenant_tender_request_writes w WHERE w.request_id=r.id AND w.tender_id=r.tender_id AND w.tenant_id=?))");
            $s->execute([$tender,$tenant]);$openRequests=(int)$s->fetchColumn();
            $finals=array_values(array_filter($documents->listing($actor,$tenant,$tender,false),static fn($document)=>$document['document_group']==='final'&&empty($document['successor_id'])));
            $contentCheck=$documents->contentCheck($actor,$tenant,$tender);
            $blockers=$contentCheck['blockers'];
            if(TenantTenderWorkspace::workflowLocked((string)$row['status_code']))$blockers[]='Die Ausschreibung befindet sich bereits in einem geschützten Freigabe-, Abgabe- oder Ergebnisstand.';
            if($openRequests)$blockers[]=$openRequests.' Preisabfrage(n) sind noch offen oder haben keinen verifizierten Abschluss im Mandantenablauf.';
            $resultText=(new TenantTenderResultText($this->pdo,$this->documentRoot))->current($actor,$tenant,$tender);
            if(!$finals&&empty($resultText['body']))$blockers[]='Es ist kein finales Dokument oder Ergebnistext vorhanden.';
            if(count($finals)>100)$blockers[]='Mehr als 100 finale Dokumente: Bitte den vorgesehenen Freigabeumfang klären.';
            $verified=0;
            if(count($finals)<=100)foreach($finals as &$document){
                try{$documents->attachmentSnapshot($actor,$tenant,$tender,(int)$document['id']);$document['verified']=true;$verified++;}
                catch(\DomainException){$document['verified']=false;}
            }unset($document);
            if(count($finals)<=100&&$verified<count($finals))$blockers[]='Mindestens ein finales Dokument ist nicht vollständig verifizierbar. Datei und Uploadbeleg prüfen.';
            if($ownsTransaction)$this->pdo->commit();
            return ['tender'=>$row,'open_requests'=>$openRequests,'documents'=>$finals,'blockers'=>$blockers,'ready'=>$blockers===[]];
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
