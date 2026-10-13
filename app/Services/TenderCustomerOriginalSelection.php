<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{TenantTenderDocuments,TenantTenderWorkspace,PermissionConflict};
use PDO;
use DomainException;
use InvalidArgumentException;

/** Copies an explicitly selected, year-authorized immutable file into the tender. */
final class TenderCustomerOriginalSelection
{
    public function __construct(private PDO $pdo,private string $root) {}

    public function import(int $actor,int $tenant,int $tender,string $expected,string $request,int $year,array $selected,array $revisions): array
    {
        if ($year<1000||$year>9999||!$selected||count($selected)>20) throw new InvalidArgumentException('Verwendungsjahr und 1 bis 20 Originaldokumente auswählen.');
        $ids=[];
        foreach ($selected as $id) {
            $id=filter_var($id,FILTER_VALIDATE_INT);
            if (!$id||$id<1||!isset($revisions[$id])||!is_int($revisions[$id])) throw new InvalidArgumentException('Ungültige Dokumentauswahl. Bitte neu laden.');
            $ids[]=$id;
        }
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        $selectedRevisions=[];foreach ($ids as $id) $selectedRevisions[$id]=$revisions[$id];
        $payload=CustomerTenderOriginals::payload([$tender,$expected,$year,$selectedRevisions]);
        $library=new CustomerTenderOriginals($this->pdo,$this->root);$documents=new TenantTenderDocuments($this->pdo,$this->root);
        if ($this->pdo->inTransaction()) throw new \LogicException('Independent import transaction required.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $row=$documents->authorize($actor,$tenant,$tender,true);$customer=(int)$row['customer_id'];
            $library->authorize($actor,$tenant,$customer);
            $prior=$library->replay($actor,$tenant,$customer,$request,$payload,'selected');
            if ($prior!==null) {$this->pdo->commit();return $prior['document_ids'];}
            if (!hash_equals(TenantTenderWorkspace::version($row),$expected)) throw new PermissionConflict('Die Ausschreibung wurde geändert. Bitte neu laden.');
            $sources=[];$total=0;
            foreach ($ids as $id) {
                $source=$library->document($actor,$tenant,$customer,$id,true);
                if ((int)$source['revision']!==$selectedRevisions[$id]) throw new PermissionConflict('Die Verwendungsjahre eines Originaldokuments wurden geändert. Bitte neu laden.');
                if (!in_array($year,$source['years'],true)) throw new DomainException('Ein Originaldokument ist für das gewählte Jahr nicht freigegeben.');
                $total+=(int)$source['size_bytes'];if ($total>CustomerTenderOriginals::LIMIT) throw new InvalidArgumentException('Die Auswahl darf zusammen maximal 64 MiB groß sein.');
                $sources[]=$source;
            }
            $targetIds=[];$snapshots=[];
            foreach ($sources as $source) {
                $target=$documents->storeCustomerOriginal($actor,$tenant,$tender,$expected,substr(hash('sha256',$request.':'.$source['id']),0,32),$source['original_name'],$library->bytes($source));
                $this->pdo->prepare('UPDATE tender_documents SET note=? WHERE id=? AND tender_id=?')->execute(['Aus Kundenakte · Verwendungsjahr '.$year,$target,$tender]);
                $targetIds[]=$target;$snapshots[]=['source_id'=>(int)$source['id'],'revision'=>(int)$source['revision'],'sha256'=>$source['sha256'],'years'=>$source['years'],'document_id'=>$target];
            }
            $receipt=['tender_id'=>$tender,'year'=>$year,'document_ids'=>$targetIds,'sources'=>$snapshots];
            $library->event($actor,$tenant,$customer,$request,$payload,'selected',$receipt);
            $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$tender,$actor,'originals.customer_selected',count($targetIds).' Originaldokument(e) aus der Kundenakte übernommen ('.$year.')',json_encode($receipt+['tenant'=>$tenant,'customer'=>$customer],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $targetIds;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();$documents->cleanupUnreferencedUploads();throw $e;
        }
    }
}
