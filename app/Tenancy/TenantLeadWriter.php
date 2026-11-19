<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Local manual workflows. External calendar and delivery state remain protected. */
final class TenantLeadWriter
{
    public function __construct(private PDO $pdo) {}

    public function allowed(int $actor, int $tenant): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'leads','',3);
        $statement=$this->pdo->prepare('SELECT '.$filter['where']);
        $statement->execute($filter['params']);
        return (bool)$statement->fetchColumn();
    }

    public function customers(int $actor,int $tenant,string $query): array
    {
        if(mb_strlen($query)>120)throw new InvalidArgumentException('Suchtext zu lang.');
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'leads','',3);
        $criteria=TenantCustomerSearch::criteria($tenant,$query,excludeBlocked:false,tokenize:false);
        $statement=$this->pdo->prepare('SELECT c.id,c.name,c.main_customer_number AS number,c.city,c.zip FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=:tenant WHERE '.implode(' AND ',$criteria['where']).' AND '.$filter['where'].' ORDER BY c.name,c.id LIMIT 20');
        $statement->execute($criteria['params']+$filter['params']);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function customer(int $actor,int $tenant,int $customer): array
    {
        if(!$this->allowed($actor,$tenant))throw new DomainException('Kein Schreibrecht für Leads.');
        $statement=$this->pdo->prepare('SELECT c.id,c.name,c.main_customer_number AS number FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=? WHERE c.id=? AND (cr.status IS NULL OR cr.status<>"archived")');
        $statement->execute([$tenant,$customer]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Unternehmen nicht verfügbar.');
    }

    private function editable(int $actor,int $tenant,int $id,bool $lock=false): array
    {
        if(!$this->allowed($actor,$tenant))throw new DomainException('Kein Schreibrecht für Leads.');
        $filter=LeadReadFilter::forUser($actor,$tenant);
        $statement=$this->pdo->prepare('SELECT l.* FROM leads l WHERE l.id=:id AND '.$filter['where'].($lock?' FOR UPDATE':''));
        $statement->execute($filter['params']+[':id'=>$id]);
        $row=$statement->fetch(PDO::FETCH_ASSOC);
        if(!$row || $row['source']!=='tenant_manual') {
            throw new DomainException('Diese Lead-Bearbeitung ist noch nicht freigegeben.');
        }
        foreach(['parent_lead_id','source_entry_id','metadata_json','is_teams_meeting','teams_join_url','teams_online_meeting_id'] as $field) {
            if(!empty($row[$field]))throw new DomainException('Dieser Lead benötigt den angebundenen Fachablauf.');
        }
        return $row;
    }

    public function context(int $actor,int $tenant,int $id): ?array
    {
        try{$row=$this->editable($actor,$tenant,$id);}catch(DomainException){return null;}
        return ['lead'=>$row,'expected'=>self::version($row)];
    }

    private static function version(array $row): string
    {
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }

    public function save(int $actor,int $tenant,int $id,int $customer,int $offer,string $expected,string $request,string $subject,string $description,?array $workflow=null,string $entry="",?array $additionalContacts=null): int
    {
        // null = Formular ohne Mehrfachauswahl: weitere Ansprechpartner bleiben unverändert.
        if($additionalContacts!==null)$additionalContacts=\App\Services\LeadContactService::postedIds([\App\Services\LeadContactService::FIELD=>$additionalContacts]);
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Ungültiger Formularbezug.');
        $entry=trim(str_replace(["\r\n","\r"],"\n",$entry));
        if(mb_strlen($entry)>10000)throw new InvalidArgumentException("Verlaufsnotiz: maximal 10.000 Zeichen.");
        $subject=trim($subject);$description=trim(str_replace(["\r\n","\r"],"\n",$description));
        foreach([$subject,$description,$entry] as $text) {
            if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Text.');
        }
        if($subject===''||mb_strlen($subject)>255||mb_strlen($description)>10000)throw new InvalidArgumentException('Betreff: 1 bis 255 Zeichen; Beschreibung: maximal 10.000 Zeichen.');
        if($id<0||$customer<1||$offer<0)throw new InvalidArgumentException('Ungültige Zuordnung.');
        $workflow=$workflow===null?null:TenantLeadWorkflow::normalize($this->pdo,$workflow);
        $payload=json_encode(['id'=>$id,'customer'=>$customer,'offer'=>$offer,'expected'=>$expected,'subject'=>$subject,'description'=>$description,'workflow'=>$workflow,'entry'=>$entry]+($additionalContacts===null?[]:['contacts'=>$additionalContacts]),JSON_THROW_ON_ERROR);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $this->customer($actor,$tenant,$customer);
            if($offer) {
                $filter=OfferReadFilter::forUser($actor,$tenant);
                $statement=$this->pdo->prepare('SELECT o.id FROM offers o WHERE o.id=:id AND o.customer_id=:customer AND o.hidden_at IS NULL AND '.implode(' AND ',$filter['where']));
                $statement->execute($filter['params']+[':id'=>$offer,':customer'=>$customer]);
                if(!$statement->fetchColumn())throw new DomainException('Angebot nicht verfügbar.');
            }
            $row=$id?$this->editable($actor,$tenant,$id,true):null;
            $statement=$this->pdo->prepare('SELECT lead_id,new_data FROM tenant_lead_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');
            $statement->execute([$tenant,$actor,$request]);$existing=$statement->fetch(PDO::FETCH_ASSOC);
            if($existing) {
                if($existing['new_data']!==$payload)throw new PermissionConflict('Dieses Formular wurde bereits anders gespeichert. Bitte neu laden.');
                if(!(new TenantLeadReader($this->pdo))->find($actor,$tenant,(int)$existing['lead_id']))throw new DomainException('Lead nicht verfügbar.');
                $this->pdo->commit();return (int)$existing['lead_id'];
            }
            if($row) {
                if((int)$row['customer_id']!==$customer||(int)$row['offer_id']!==$offer)throw new DomainException('Die Zuordnung darf hier nicht geändert werden.');
                if(!hash_equals(self::version($row),$expected))throw new PermissionConflict('Der Lead wurde inzwischen geändert. Bitte neu laden.');
                $statement=$this->pdo->prepare('UPDATE leads SET subject=?,description=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?');
                $statement->execute([$subject,$description,$actor,$tenant,$id]);
            } else {
                if($expected!=='')throw new InvalidArgumentException('Ungültiger Anlagebezug.');
                $statement=$this->pdo->prepare("INSERT INTO leads(tenant_id,customer_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,source,source_reference,created_at,updated_at)
                    VALUES(?,?,?,?,?,?,'request','open',?,?,'tenant_manual',?,NOW(),NOW())");
                $statement->execute([$tenant,$customer,$offer?:null,$actor,$actor,$actor,$subject,$description,$request]);
                // Resolve by unique identity: AuditedPDO may insert an audit row itself.
                $statement=$this->pdo->prepare("SELECT id FROM leads WHERE tenant_id=? AND source='tenant_manual' AND source_reference=?");
                $statement->execute([$tenant,$request]);$id=(int)$statement->fetchColumn();
                if(!$id)throw new \RuntimeException('Lead konnte nicht verifiziert werden.');
            }
            if($workflow!==null) {
                // Revalidate catalogs inside the transaction; retain the original closing time on edits.
                $workflow=TenantLeadWorkflow::normalize($this->pdo,array_map(static fn($value)=>(string)$value,$workflow));
                $workflow['responsible_user_id']=$workflow['responsible_user_id']?:($row['responsible_user_id']??$actor);
                if($additionalContacts!==null) {
                    [$workflow['customer_contact_id'],$additionalContacts]=\App\Services\LeadContactService::normalize((int)$workflow['customer_contact_id'],$additionalContacts);
                    (new TenantLeadPeople($this->pdo))->validateAdditional($actor,$tenant,$customer,$additionalContacts);
                }
                (new TenantLeadPeople($this->pdo))->validate($actor,$tenant,$customer,$workflow);
                $workflow['customer_contact_id']=$workflow['customer_contact_id']?:null;
                $closed=\App\Services\LeadCatalogService::isClosed($this->pdo,$workflow['status_code']);
                $completed=$closed?($row['completed_at']??date('Y-m-d H:i:s')):null;
                $assignments=implode(',',array_map(static fn($field)=>$field.'=?',TenantLeadWorkflow::FIELDS));
                $statement=$this->pdo->prepare('UPDATE leads SET '.$assignments.',completed_at=? WHERE tenant_id=? AND id=?');
                $statement->execute([...array_values($workflow),$completed,$tenant,$id]);
                if($additionalContacts!==null)\App\Services\LeadContactService::replace($this->pdo,$id,(int)($workflow['customer_contact_id']??0),$additionalContacts,$actor);
            }
            if($entry!=='') {
                $statement=$this->pdo->prepare('INSERT INTO lead_entries(lead_id,user_id,entry_text,follow_up_at,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW())');
                $statement->execute([$id,$actor,$entry,$workflow['follow_up_at']??$row['follow_up_at']??null]);
            }
            $statement=$this->pdo->prepare('INSERT INTO tenant_lead_write_audit(tenant_id,lead_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,?,?,?)');
            $statement->execute([$tenant,$id,$actor,$request,$row?'edit':'create',$row?json_encode(array_intersect_key($row,array_flip(['subject','description','completed_at',...TenantLeadWorkflow::FIELDS])),JSON_THROW_ON_ERROR):null,$payload]);
            $this->pdo->commit();return $id;
        } catch(Throwable $error) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }
    }
}
