<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;

use App\Services\{CustomerDocumentService,CustomerDocumentContactService,OfferCompanyService};
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Existing letter save/restore semantics, with live source and destination rights and atomic history. */
final class TenantCustomerDocumentMutation
{
    public function __construct(private readonly PDO $pdo) {}

    public function state(int $actor,int $tenant,int $document,string $action='edit'): string
    {
        $right=$this->right($action);
        $this->begin(false);
        try {
            $row=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,$right);
            if ($row['document_type']!=='letter') throw new DomainException('Kein Anschreiben.');
            $state=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($row['offer_id']??0),$document,false);
            $this->pdo->commit();return TenantCustomerDocumentState::version($state);
        } catch (Throwable $error) { $this->rollback();throw $error; }
    }

    public function save(int $actor,int $tenant,int $document,string $expected,string $request,array $input): array
    {
        return $this->execute($actor,$tenant,$document,$expected,$request,'edit',$input);
    }

    public function create(int $actor,int $tenant,string $request,array $input): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentanlage benötigt eine eigene Transaktion.');
        if (!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('Ungültiger Dokumentauftrag.');
        $payload=array_intersect_key($input,array_flip(['customer_id','customer_contact_id','offer_id','offer_company_id','title','subject','body_html','document_date','attachment_ids','responsible_user_id','responsible_user_original']));
        ksort($payload);$hash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
        // Hold the same advisory numbering lock through commit. The legacy allocator releases its own nested acquisition.
        $lock='customer_document_number_'.date('Y');$q=$this->pdo->prepare('SELECT GET_LOCK(?,8)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new DomainException('Dokumentennummernkreis ist derzeit gesperrt.');
        try {
            $this->begin(true);
            $company=$this->id($input['offer_company_id']??null);
            if (!OfferCompanyService::find($this->pdo,$company,true)) throw new InvalidArgumentException('Bitte ein aktives absendendes Unternehmen auswählen.');
            $values=$this->values($actor,$tenant,['offer_company_id'=>$company],$input,false,'documents.edit');
            CustomerDocumentService::requireDocumentVersionsReady($this->pdo);
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_operations WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$actor,$request]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if ($old['action_code']!=='create' || !hash_equals($old['payload_sha256'],$hash) || !(int)$old['document_id']) throw new PermissionConflict('Dokumentauftrag bereits anders verwendet.');
                (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,(int)$old['document_id'],'documents.edit');
                $this->pdo->commit();return ['document_id'=>(int)$old['document_id'],'already_applied'=>true];
            }
            $q=$this->pdo->prepare('INSERT INTO tenant_document_operations(tenant_id,actor_id,request_key,action_code,payload_sha256) VALUES(?,?,?,"create",?)');$q->execute([$tenant,$actor,$request,$hash]);$operation=CustomerDocumentInsertId::last($this->pdo,'tenant_document_operations');
            $q=$this->pdo->prepare('INSERT INTO customer_documents(tenant_id,customer_id,customer_contact_id,offer_id,offer_company_id,document_type,title,subject,body_html,document_date,status,public_token,created_by,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,"letter",?,?,?,?,"draft",?,?,?,NOW(),NOW())');
            $q->execute([$tenant,$values['customer'],$values['contact']?:null,$values['offer']?:null,$company,$values['title'],$values['subject'],$values['body'],$values['date'],bin2hex(random_bytes(32)),$actor,$actor]);$document=CustomerDocumentInsertId::last($this->pdo,'customer_documents');
            CustomerDocumentService::reserveDocumentNumber($this->pdo,$values['customer'],$document);
            $this->attachments($actor,$tenant,$document,$values['customer'],$input['attachment_ids']??[]);
            CustomerDocumentContactService::saveTenant($this->pdo,$tenant,$document,$input,$actor);
            $version=CustomerDocumentService::createVersion($this->pdo,$document,$actor);
            CustomerDocumentService::event($this->pdo,$document,'created',$actor,'','',['tenant_id'=>$tenant,'request'=>$request]);
            $this->pdo->prepare('UPDATE tenant_document_operations SET document_id=? WHERE id=?')->execute([$document,$operation]);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.create","customer_document",?,?,NOW())')->execute([$actor,(string)$document,json_encode(['tenant_id'=>$tenant,'request'=>$request,'version'=>$version],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['document_id'=>$document,'already_applied'=>false,'version'=>$version];
        } catch (Throwable $error) {$this->rollback();throw $error;}
        finally {$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }

    public function restore(int $actor,int $tenant,int $document,string $expected,string $request,int $version): array
    {
        if ($version<1) throw new InvalidArgumentException('Ungültige Dokumentversion.');
        return $this->execute($actor,$tenant,$document,$expected,$request,'restore_version',['version_id'=>$version]);
    }

    private function execute(int $actor,int $tenant,int $document,string $expected,string $request,string $action,array $input): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected) || !preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('Ungültiger Dokumentauftrag.');
        // Only business values form the replay identity; CSRF/signature wrappers may be renewed.
        $payload=array_intersect_key($input,array_flip(['customer_id','customer_contact_id','offer_id','title','subject','body_html','document_date','attachment_ids','responsible_user_id','responsible_user_original','version_id']));
        ksort($payload);$hash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
        $this->begin(true);
        try {
            $access=new TenantCustomerDocumentAccess($this->pdo);$right=$this->right($action);
            $row=$access->document($actor,$tenant,$document,$right,true);
            if ($row['document_type']!=='letter') throw new DomainException('Kein Anschreiben.');
            CustomerDocumentService::requireDocumentVersionsReady($this->pdo);
            $q=$this->pdo->prepare('SELECT id,user_id,metadata_json FROM customer_document_events WHERE document_id=? AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(metadata_json),metadata_json,"{}"),"$.tenant_mutation.request"))=?');
            $q->execute([$document,$request]);$previous=$q->fetchAll(PDO::FETCH_ASSOC);
            if ($previous) {
                $binding=json_decode($previous[0]['metadata_json'],true,512,JSON_THROW_ON_ERROR)['tenant_mutation'];
                if (count($previous)!==1 || (int)$previous[0]['user_id']!==$actor || $binding!==['tenant'=>$tenant,'action'=>$action,'request'=>$request,'expected'=>$expected,'payload_hash'=>$hash]) throw new PermissionConflict('Dokumentauftrag bereits anders verwendet.');
                $this->pdo->commit();return ['document_id'=>$document,'already_applied'=>true];
            }
            $state=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($row['offer_id']??0),$document,true);
            if (!hash_equals($expected,TenantCustomerDocumentState::version($state))) throw new PermissionConflict('Das Dokument wurde zwischenzeitlich geändert. Ihre Eingaben wurden nicht gespeichert.');
            $restoring=$action==='restore_version';$source=null;
            if ($restoring) {
                $q=$this->pdo->prepare('SELECT version_number,snapshot_json FROM customer_document_versions WHERE id=? AND document_id=?');
                $q->execute([$input['version_id'],$document]);$version=$q->fetch(PDO::FETCH_ASSOC);
                if (!$version) throw new DomainException('Dokumentversion nicht verfügbar.');
                $input=json_decode($version['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
                if (!is_array($input)) throw new DomainException('Dokumentversion beschädigt.');
                $source=(int)$version['version_number'];
            }
            $values=$this->values($actor,$tenant,$row,$input,$restoring,$right);
            if (!$restoring) {
                $q=$this->pdo->prepare('SELECT COUNT(*) FROM customer_document_versions WHERE document_id=?');$q->execute([$document]);
                if (!(int)$q->fetchColumn()) CustomerDocumentService::createVersion($this->pdo,$document,$actor,'baseline');
            }
            $this->pdo->prepare('UPDATE customer_documents SET customer_id=?,customer_contact_id=?,offer_id=?,offer_company_id=?,title=?,subject=?,body_html=?,document_date=?,status="draft",public_enabled=0,updated_by=?,updated_at=NOW() WHERE id=? AND tenant_id=?')->execute([
                $values['customer'],$values['contact']?:null,$values['offer']?:null,$values['company'],$values['title'],$values['subject'],$values['body'],$values['date'],$actor,$document,$tenant]);
            $this->pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=?')->execute([$document]);
            $this->attachments($actor,$tenant,$document,$values['customer'],$input['attachment_ids']??[]);
            $contactInput=$restoring?['responsible_user_id'=>$input['responsible_user_id']??null]:$input;
            CustomerDocumentContactService::saveTenant($this->pdo,$tenant,$document,$contactInput,$actor,$restoring);
            $number=CustomerDocumentService::createVersion($this->pdo,$document,$actor,$restoring?'restore':'save',$source);
            $metadata=['tenant_mutation'=>['tenant'=>$tenant,'action'=>$action,'request'=>$request,'expected'=>$expected,'payload_hash'=>$hash]];
            if ($restoring) $metadata+=['source_version_number'=>$source,'new_version_number'=>$number];
            $q=$this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,metadata_json,created_at) VALUES(?,?,?,?,NOW())');
            $q->execute([$document,$restoring?'version_restored':'updated',$actor,json_encode($metadata,JSON_THROW_ON_ERROR)]);
            $event=CustomerDocumentInsertId::last($this->pdo,'customer_document_events');
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?, ?,"customer_document",?,?,NOW())')->execute([$actor,'customer_document.'.$action,(string)$document,json_encode(['tenant_id'=>$tenant,'event_id'=>$event,'request'=>$request,'version'=>$number],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['document_id'=>$document,'version'=>$number,'already_applied'=>false];
        } catch (Throwable $error) { $this->rollback();throw $error; }
    }

    private function values(int $actor,int $tenant,array $row,array $input,bool $restore,string $right): array
    {
        $customer=$this->id($input['customer_id']??null);$contact=$this->id($input['customer_contact_id']??0,true);$offer=$this->id($input['offer_id']??0,true);
        $company=(int)($restore?($input['offer_company_id']??$row['offer_company_id']):$row['offer_company_id']);
        if ($restore && !OfferCompanyService::find($this->pdo,$company)) $company=OfferCompanyService::defaultId($this->pdo);
        if ($contact) {
            $q=$this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');$q->execute([$contact,$customer]);
            if (!$q->fetchColumn()) {if ($restore) $contact=0;else throw new InvalidArgumentException('Der Ansprechpartner gehört nicht zum ausgewählten Kunden.');}
        }
        if ($offer) {
            $q=$this->pdo->prepare('SELECT tenant_id,customer_id,offer_company_id FROM offers WHERE id=?');$q->execute([$offer]);$linked=$q->fetch(PDO::FETCH_ASSOC);
            // A deleted historical reference is cleared as before; an existing foreign reference is never adopted.
            if ($linked && (int)$linked['tenant_id']!==$tenant) throw new DomainException('Angebotsbezug überschreitet die Mandantengrenze.');
            if (!$linked || (int)$linked['customer_id']!==$customer) {
                if ($restore) $offer=0;else throw new InvalidArgumentException('Das Angebot gehört nicht zum ausgewählten Kunden.');
            } elseif ($restore) $company=(int)$linked['offer_company_id'];
            elseif ($company!==(int)$linked['offer_company_id']) throw new InvalidArgumentException('Das absendende Unternehmen muss mit dem Angebot übereinstimmen.');
        }
        (new TenantCustomerDocumentAccess($this->pdo))->context($actor,$tenant,$customer,$offer,$right);
        if (!OfferCompanyService::find($this->pdo,$company)) throw new InvalidArgumentException('Absendendes Unternehmen nicht verfügbar.');
        (new TenantOfferResources($this->pdo))->require($tenant,'company',$company);
        foreach (['title','subject','body_html','document_date'] as $field) if (!is_string($input[$field]??null)) throw new InvalidArgumentException('Unvollständige Dokumentdaten.');
        $title=trim($input['title']);$subject=trim($input['subject']);$date=trim($input['document_date']);
        $body=$restore?$input['body_html']:CustomerDocumentService::sanitizeBodyHtml($input['body_html']);
        if (!$restore && $title==='') $title=$subject;
        if ($title==='' || $subject==='' || ($restore?$body==='':trim(strip_tags($body))==='')) throw new InvalidArgumentException('Titel, Betreff und Brieftext sind Pflichtfelder.');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$parts) || (!$restore && !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))) throw new InvalidArgumentException('Bitte ein gültiges Dokumentdatum eingeben.');
        return compact('customer','contact','offer','company','title','subject','body','date');
    }

    private function attachments(int $actor,int $tenant,int $document,int $customer,mixed $values): void
    {
        if (!is_array($values)) throw new InvalidArgumentException('Ungültige Dokumentanlagen.');
        $ids=[];foreach ($values as $value) {$id=$this->id($value,true);if ($id) $ids[$id]=$id;}
        $rows=[];
        foreach ($ids as $id) {
            $q=$this->pdo->prepare('SELECT * FROM customer_documents WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int)$row['customer_id']!==$customer || $row['document_type']!=='upload') continue;
            if ((int)$row['tenant_id']!==$tenant) throw new DomainException('Dokumentanlage überschreitet die Mandantengrenze.');
            (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$id);
            $rows[]=$id;
        }
        $this->pdo->prepare('DELETE FROM customer_document_attachments WHERE document_id=?')->execute([$document]);
        $q=$this->pdo->prepare('INSERT INTO customer_document_attachments(document_id,attachment_document_id,sort_order,created_at) VALUES(?,?,?,NOW())');
        foreach ($rows as $sort=>$id) $q->execute([$document,$id,($sort+1)*10]);
    }

    private function id(mixed $value,bool $optional=false): int
    {
        if ($optional && ($value===null || $value==='' || $value===0 || $value==='0')) return 0;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value) || filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Ungültiger Dokumentbezug.');
        return (int)$value;
    }
    private function right(string $action): string {return match($action){'edit'=>'documents.edit','restore_version'=>'documents.version.restore',default=>throw new InvalidArgumentException('Ungültige Dokumentaktion.')};}
    private function begin(bool $write): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandanten-Dokumentbetrieb nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentänderung benötigt eine eigene Transaktion.');
        $this->pdo->exec($write?'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE':'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
    }
    private function rollback(): void {if ($this->pdo->inTransaction()) $this->pdo->rollBack();}
}
