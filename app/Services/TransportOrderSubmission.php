<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** One immutable reviewed submission joins the existing order transaction. */
final class TransportOrderSubmission
{
    private array $copies=[];
    private bool $committed=false;
    public function __construct(public readonly string $form,public readonly array $draft,public readonly array $access,public readonly array $data) {}
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,'public_transport_orders') && DatabaseSchema::tableExists($pdo,'public_transport_order_parts');
    }
    public function previous(PDO $pdo): ?array
    {
        $q=$pdo->prepare('SELECT r.token,r.id request_id,r.lead_id FROM public_transport_orders o JOIN public_lead_requests r ON r.id=o.request_id WHERE o.submission_hash=? AND o.customer_id=? AND o.access_id=?');
        $q->execute([hash('sha256',$this->form),$this->draft['customer_id'],$this->draft['access_id']]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function authorize(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) throw new RuntimeException('Transportauftrag benötigt eine Transaktion.');
        $q=$pdo->prepare("SELECT t.token_hash FROM customer_request_access_tokens t JOIN customers c ON c.id=t.customer_id WHERE t.id=? AND t.customer_id=? AND t.access_type IN ('order','document_order') AND t.is_active=1 AND (t.expires_at IS NULL OR t.expires_at>=NOW()) AND COALESCE(c.status,'active') NOT IN ('blocked','archived') FOR UPDATE");
        $q->execute([$this->draft['access_id'],$this->draft['customer_id']]);$hash=$q->fetchColumn();
        if (!is_string($hash) || !hash_equals($this->draft['binding'],$hash)) throw new RuntimeException('Der Bestellzugang ist nicht mehr gültig.');
        // Customer row is locked by the authorization query; reject a changed catalog selection.
        if ($this->data['booking_link'] ?? null) CustomerTimeSlotBookingLinks::selection($pdo,(int)$this->draft['customer_id'],$this->data['booking_link']['id']);
    }
    /** Copy and verify outside the short database transaction; retain draft originals on errors. */
    public function prepare(): void
    {
        $dir=LeadDocumentStorageService::root().'/transport-'.bin2hex(random_bytes(24));
        if (!mkdir($dir,0700)) throw new RuntimeException('Dokumentenablage nicht verfügbar.');
        try {
            foreach ($this->data['parts'] as $part) foreach (['order','delivery'] as $kind) {
                $source=TransportOrderDraft::path($this->form,$part['id'],$kind);
                $document=$this->draft['parts'][$part['id']]['documents'][$kind];
                $target=$dir.'/'.$part['id'].'-'.$kind.'.pdf';
                $this->copies[$part['id']][$kind]=['path'=>$target,'document'=>$document];
                if (!copy($source,$target) || !chmod($target,0600) || filesize($target)!==$document['size'] || !hash_equals($document['sha256'],hash_file('sha256',$target))) throw new RuntimeException('Ein Dokument wurde verändert oder konnte nicht vollständig gespeichert werden.');
            }
        } catch (\Throwable $e) {$this->rollback();@rmdir($dir);throw $e;}
    }
    public function store(PDO $pdo,int $requestId,int $leadId): void
    {
        if (!$pdo->inTransaction() || count($this->copies)!==count($this->data['parts'])) throw new RuntimeException('Dokumentzuordnung nicht vorbereitet.');
        $columns='request_id,submission_hash,customer_id,access_id,notes_json';
        $values=[$requestId,hash('sha256',$this->form),$this->draft['customer_id'],$this->draft['access_id'],$this->data['notes']];
        if ($this->data['booking_link'] ?? null) {
            $columns.=',booking_link_json';$values[]=json_encode($this->data['booking_link'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }
        $pdo->prepare('INSERT INTO public_transport_orders ('.$columns.',created_at) VALUES ('.implode(',',array_fill(0,count($values),'?')).',NOW())')->execute($values);
        $fileInsert=$pdo->prepare("INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (?,NULL,?,?,'application/pdf',?,?,NOW())");
        $partInsert=$pdo->prepare('INSERT INTO public_transport_order_parts (request_id,position_no,fields_json,notes_json,extracted_json,order_document_id,delivery_document_id) VALUES (?,?,?,?,?,?,?)');
        foreach ($this->data['parts'] as $i=>$part) {
            $ids=[];
            foreach ($this->copies[$part['id']] as $kind=>$copy) {
                $name='Teilauftrag '.($i+1).' - '.($kind==='order'?'CMR-Auftrag':'Lieferschein').' - '.$copy['document']['name'];
                $fileInsert->execute([$leadId,UploadFilename::normalize($name,'Dokument.pdf',250),basename($copy['path']),$copy['document']['size'],basename(dirname($copy['path'])).'/'.basename($copy['path'])]);
                $ids[$kind]=(int)$pdo->lastInsertId();
                if (!$ids[$kind]) throw new RuntimeException('Dokument-ID fehlt.');
            }
            $partInsert->execute([$requestId,$i+1,json_encode($part['fields'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$part['notes'],json_encode($this->draft['parts'][$part['id']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$ids['order'],$ids['delivery']]);
        }
        $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (?,NULL,?,NULL,NOW(),NOW())')->execute([$leadId,'Transportauftrag: '.count($this->data['parts']).' vom Kunden geprüfte Teilaufträge mit je CMR / Transportauftrag und Lieferschein. Bestellzugang #'.$this->draft['access_id'].'.']);
    }
    public function committed(): void {$this->committed=true;}
    /** Read only the verified, committed copies; never attach temporary draft files. */
    public function mailAttachments(): array
    {
        if (!$this->committed || count($this->copies)!==count($this->data['parts'])) throw new RuntimeException('Dokumente des Transportauftrags sind nicht vollständig gespeichert.');
        $attachments=[];
        foreach ($this->data['parts'] as $i=>$part) foreach (['order','delivery'] as $kind) {
            $copy=$this->copies[$part['id']][$kind]??null;
            if (!is_array($copy) || !is_file($copy['path']) || filesize($copy['path'])!==$copy['document']['size']) throw new RuntimeException('Ein gespeicherter Mailanhang fehlt oder wurde verändert.');
            $content=file_get_contents($copy['path']);
            if (!is_string($content) || strlen($content)!==$copy['document']['size'] || !hash_equals($copy['document']['sha256'],hash('sha256',$content))) throw new RuntimeException('Ein gespeicherter Mailanhang konnte nicht verifiziert werden.');
            $name='Teilauftrag '.($i+1).' - '.($kind==='order'?'CMR-Auftrag':'Lieferschein').' - '.$copy['document']['name'];
            $attachments[]=['name'=>UploadFilename::normalize($name,'Dokument.pdf',250),'mime'=>'application/pdf','content'=>$content];
        }
        return $attachments;
    }
    public function rollback(): void
    {
        if ($this->committed) return;
        foreach ($this->copies as $pair) foreach ($pair as $copy) {if (is_file($copy['path'])) @unlink($copy['path']);@rmdir(dirname($copy['path']));}
        $this->copies=[];
    }
    public function summary(bool $includeBooking=true): string
    {
        $variables=['{customer.name}'=>(string)$this->access['name'],'{transport.part_count}'=>(string)count($this->data['parts'])];
        $out=['Transportauftrag mit '.count($this->data['parts']).' Teilaufträgen',TransportOrderFields::plainNotes($this->data['notes'],$variables)];
        if ($includeBooking && ($this->data['booking_link'] ?? null)) $out[]='Zeitfensterbuchung: '.$this->data['booking_link']['label'].' – '.$this->data['booking_link']['url'];
        foreach ($this->data['parts'] as $i=>$part) {
            $out[]="\nTeilauftrag ".($i+1);
            foreach ($part['fields'] as $key=>$value) if ($value!=='') {
                if (str_ends_with($key,'_country')) $value=CountryDisplayService::name($value);
                $out[]=TransportOrderFields::LABELS[$key].': '.$value;
            }
            $out[]=TransportOrderFields::plainNotes($part['notes'],$variables+['{order.reference}'=>$part['fields']['reference']]);
        }
        return implode("\n",$out);
    }
    public function requestData(): array
    {
        $first=$this->data['parts'][0]['fields'];
        // Legacy projection is only an integration envelope; grouped records remain authoritative.
        $data=['request_kind'=>'order','company_name'=>$this->access['name'],'contact_name'=>$this->access['name'],'email'=>$this->access['email']??'','phone'=>$this->access['phone']??'','service_type'=>'other','package_count'=>0,'package_type'=>'','weight_kg'=>0,'stackable'=>'unknown','goods_description'=>'Siehe Teilaufträge','notes'=>$this->summary(),'privacy_accepted'=>1,'customer_id'=>$this->draft['customer_id'],'customer_contact_id'=>null];
        foreach (['pickup_company','pickup_street','pickup_zip','pickup_city','pickup_country','delivery_company','delivery_street','delivery_zip','delivery_city','delivery_country'] as $key) $data[$key]=$first[$key];
        foreach (['street','zip','city','country_code','uid_number'] as $key) $data[$key]=$this->access[$key]??'';
        return $data;
    }
}
