<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use App\Core\Audit;
final class LeadDocumentService
{
    public static function find(PDO $pdo,int $leadId,int $documentId): ?array
    {
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        $stmt=$pdo->prepare('SELECT d.* FROM lead_documents d JOIN leads l ON l.id=d.lead_id WHERE d.id=:doc_id AND d.lead_id=:lead_id AND '.$scope['where']);
        $stmt->execute([':doc_id'=>$documentId,':lead_id'=>$leadId]+$scope['params']);return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public static function download(PDO $pdo,int $leadId,int $documentId,?string $projectRoot=null): array
    {
        $document=self::find($pdo,$leadId,$documentId);
        if(!$document)throw new RuntimeException('Dokument nicht gefunden.');
        $file=LeadDocumentStorageService::absolutePath($document,$projectRoot);
        if(!is_readable($file))throw new RuntimeException('Datei nicht gefunden.');
        $size=filesize($file);if($size===false)throw new RuntimeException('Dateigröße konnte nicht ermittelt werden.');
        return $document+['absolute_path'=>$file,'actual_size'=>$size];
    }
    public static function delete(PDO $pdo,int $leadId,int $documentId,?int $actorId,?string $projectRoot=null): void
    {
        $document=self::find($pdo,$leadId,$documentId);if(!$document)return;
        // Resolve confinement before deleting. Missing files do not block removal of a stale row.
        try{$file=LeadDocumentStorageService::absolutePath($document,$projectRoot);}
        catch(RuntimeException){$file=null;}
        $ownedTransaction=!$pdo->inTransaction();
        if($ownedTransaction)$pdo->beginTransaction();
        try {
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireChild('document',$documentId,$leadId,true);
            $pdo->prepare('DELETE FROM lead_documents WHERE id=:doc_id AND lead_id=:lead_id')->execute([':doc_id'=>$documentId,':lead_id'=>$leadId]);
            if($ownedTransaction)$pdo->commit();
        } catch(\Throwable $error) {
            if($ownedTransaction && $pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
        if($file!==null)@unlink($file);
        Audit::log('lead.document.deleted',$actorId,'lead',(string)$leadId,['document_id'=>$documentId,'name'=>$document['original_name']]);
        LeadResponsibleNotificationService::notify($pdo,$leadId,$actorId,'Dokument gelöscht: '.(string)$document['original_name']);
    }
}
