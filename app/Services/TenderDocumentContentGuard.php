<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;
use PDO;

/** Compare file contents within one tender, under the caller's tender row lock. */
final class TenderDocumentContentGuard
{
    public const DUPLICATE = 'Originaldokument und Ergebnisdokument dürfen nicht denselben Dateiinhalt haben. Bitte laden Sie das bearbeitete Ergebnis hoch; ein anderer Dateiname genügt nicht.';

    public static function assertDistinct(PDO $pdo, string $projectRoot, int $tender, string $group, string $sha256, bool $tenantWorkflow=false): void
    {
        $opposite=match($group){'original'=>'final','final'=>'original',default=>null};
        if($opposite===null)return;
        if(!$pdo->inTransaction())throw new \LogicException('Document comparison requires a locked tender transaction.');
        // Include retained previous versions, but exclude explicitly removed documents.
        $sql='SELECT d.storage_path FROM tender_documents d WHERE d.tender_id=? AND d.document_group=?';
        if($tenantWorkflow)$sql.=' AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=d.id)';
        if($tenantWorkflow)$sql.=' AND '.\App\Tenancy\TenantTenderDocuments::excludeSupplementsSql('d');
        if($tenantWorkflow&&$opposite==='final')$sql.=' AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_versions v WHERE v.previous_document_id=d.id)';
        if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$sql.=' FOR UPDATE';
        $s=$pdo->prepare($sql);$s->execute([$tender,$opposite]);
        $paths=$s->fetchAll(PDO::FETCH_COLUMN);
        if(!$paths)return;
        foreach($paths as $relative){
            if(hash_equals(self::fileHash($projectRoot,$tender,$relative),$sha256))throw new InvalidArgumentException(self::DUPLICATE);
        }
    }

    /** Authorized callers use this for existing documents; this does not change stored evidence. */
    public static function inspectExisting(PDO $pdo,string $projectRoot,int $tender): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Content inspection requires a transaction.');
        $s=$pdo->prepare("SELECT d.id,d.original_name,d.document_group,d.storage_path FROM tender_documents d WHERE d.tender_id=? AND d.document_group IN ('original','final') AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=d.id) AND (d.document_group='original' OR NOT EXISTS(SELECT 1 FROM tenant_tender_document_versions v WHERE v.previous_document_id=d.id)) AND ".\App\Tenancy\TenantTenderDocuments::excludeSupplementsSql('d')." ORDER BY d.id".($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' LOCK IN SHARE MODE':''));
        $s->execute([$tender]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $originals=array_filter($rows,static fn(array $row):bool=>$row['document_group']==='original');
        $finals=array_filter($rows,static fn(array $row):bool=>$row['document_group']==='final');
        $blockers=[];$duplicates=[];$hashes=[];
        if(!$originals||!$finals)return compact('blockers','duplicates');
        try{
            foreach($originals as $row)$hashes[self::fileHash($projectRoot,$tender,$row['storage_path'])][]=$row;
            foreach($finals as $row){
                $hash=self::fileHash($projectRoot,$tender,$row['storage_path']);
                foreach($hashes[$hash]??[] as $original)$duplicates[]=['original_id'=>(int)$original['id'],'original_name'=>$original['original_name'],'result_id'=>(int)$row['id'],'result_name'=>$row['original_name']];
            }
        }catch(InvalidArgumentException $error){$blockers[]=$error->getMessage().' Freigabe und Abgabe bleiben bis zur Prüfung gesperrt.';}
        if($duplicates)$blockers[]='Original- und Ergebnisdokumente haben denselben Dateiinhalt. Freigabe und Abgabe sind gesperrt. Bitte hinterlegen Sie ein bearbeitetes Ergebnis; ein anderer Dateiname genügt nicht.';
        return compact('blockers','duplicates');
    }

    private static function fileHash(string $projectRoot,int $tender,mixed $relative): string
    {
        $directory=realpath($projectRoot);
        if($directory===false)throw new InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden: Dokumentenverzeichnis fehlt.');
        foreach(['storage','tender_documents',(string)$tender] as $part){
            $directory.='/'.$part;
            if(is_link($directory)||!is_dir($directory)||realpath($directory)!==$directory)throw new InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden: Dokumentenverzeichnis ist nicht verfügbar.');
        }
        if(!is_string($relative)||!preg_match('~\A'.$tender.'/[^/\\\\\x00]+\z~D',$relative)||in_array(basename($relative),['.','..'],true))throw new InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden: ungültige Dateizuordnung.');
        $path=$directory.'/'.basename($relative);
        if(is_link($path)||!is_file($path)||realpath($path)!==$path)throw new InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden: vorhandenes Dokument ist nicht verfügbar.');
        // Stream the actual bytes, including legacy uploads without a stored hash.
        $existing=hash_file('sha256',$path);
        if($existing===false)throw new InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden: vorhandenes Dokument ist nicht lesbar.');
        return $existing;
    }
}
