<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use PDO;
use RuntimeException;

/** Explicit CLI maintenance only; never parses PDFs while rendering a list. */
final class TransportOrderDateBackfill
{
    public function __construct(private PDO $pdo,private ?string $projectRoot=null) {}

    public function run(int $actor,int $after=0,int $limit=25,bool $apply=false): array
    {
        if(!SysadminAccess::allows($this->pdo,$actor))throw new RuntimeException('Aktiver globaler Sysadmin erforderlich.',403);
        if($after<0 || $limit<1 || $limit>100)throw new RuntimeException('Batch muss 1 bis 100 Datensätze umfassen.');
        $q=$this->pdo->prepare("SELECT p.id,p.order_document_id,p.extracted_json,d.storage_path,d.original_name,d.file_size
            FROM public_transport_order_parts p JOIN public_lead_requests r ON r.id=p.request_id
            JOIN lead_documents d ON d.id=p.order_document_id AND d.lead_id=r.lead_id
            WHERE p.id>? AND JSON_VALID(p.extracted_json) AND JSON_CONTAINS_PATH(p.extracted_json,'one','$.extracted.order_date')=0
            ORDER BY p.id LIMIT ".$limit);
        $q->execute([$after]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$results=[];$next=$after;
        foreach($rows as $row) {
            $next=(int)$row['id'];
            try {
                $snapshot=json_decode($row['extracted_json'],true,16,JSON_THROW_ON_ERROR);
                $expected=$snapshot['documents']['order']['sha256']??null;
                if(!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected) || !is_array($snapshot['extracted']??null))throw new RuntimeException('Dokumentnachweis fehlt.');
                $path=LeadDocumentStorageService::absolutePath($row,$this->projectRoot);
                if(filesize($path)!==(int)$row['file_size'] || filesize($path)>TransportOrderDraft::MAX_FILE_BYTES || !hash_equals($expected,hash_file('sha256',$path)))throw new RuntimeException('Dokumentintegrität nicht bestätigt.');
                $date=TransportDocumentParser::orderDate((new TransportDocumentTextExtractor())->extract($path));
                if(!hash_equals($expected,hash_file('sha256',$path)))throw new RuntimeException('Dokument wurde während der Prüfung geändert.');
                if($apply) {
                    $this->pdo->beginTransaction();
                    try {
                        if(!SysadminAccess::allows($this->pdo,$actor,true))throw new RuntimeException('Globale Berechtigung entzogen.',403);
                        // Compare the snapshot and current document relationship; preserve every existing JSON key.
                        $update=$this->pdo->prepare("UPDATE public_transport_order_parts p JOIN public_lead_requests r ON r.id=p.request_id JOIN lead_documents d ON d.id=p.order_document_id AND d.lead_id=r.lead_id
                            SET p.extracted_json=JSON_SET(p.extracted_json,'$.extracted.order_date',?)
                            WHERE p.id=? AND p.order_document_id=? AND BINARY p.extracted_json=BINARY ? AND d.storage_path=? AND d.file_size=?");
                        $update->execute([$date,$row['id'],$row['order_document_id'],$row['extracted_json'],$row['storage_path'],$row['file_size']]);
                        if($update->rowCount()!==1)throw new RuntimeException('Datensatz zwischenzeitlich geändert.',409);
                        $audit=$this->pdo->prepare("INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,message,new_data,created_at) VALUES (?,'transport_order.cmr_date_extracted','transport_order_part',?,'Auftragsdatum aus unverändertem CMR ergänzt',?,NOW())");
                        $audit->execute([$actor,(string)$row['id'],json_encode(['document_id'=>(int)$row['order_document_id'],'sha256'=>$expected,'order_date'=>$date],JSON_THROW_ON_ERROR)]);
                        $this->pdo->commit();
                    } catch (\Throwable $error) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
                }
                $results[]=['part_id'=>(int)$row['id'],'order_date'=>$date,'status'=>$apply?'saved':'preview'];
            } catch (\Throwable $error) {
                $results[]=['part_id'=>(int)$row['id'],'status'=>'error','message'=>$error instanceof RuntimeException?$error->getMessage():'Verarbeitung fehlgeschlagen; keine Änderung gespeichert.'];
            }
        }
        return ['applied'=>$apply,'next_after'=>$next,'count'=>count($rows),'rows'=>$results];
    }
}
