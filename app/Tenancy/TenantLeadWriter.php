<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Local manual enquiries only. No calendar, delivery or integration side effects. */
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
        $needle='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        $statement=$this->pdo->prepare("SELECT c.id,c.name,c.main_customer_number AS number,c.city,c.zip
            FROM customers c JOIN customer_tenant_relations cr ON cr.customer_id=c.id WHERE cr.tenant_id=:customer_tenant AND ".$filter['where']."
            AND (cr.status IS NULL OR cr.status<>'archived')
            AND (c.name LIKE :name ESCAPE '!' OR c.main_customer_number LIKE :number ESCAPE '!' OR c.city LIKE :city ESCAPE '!' OR c.zip LIKE :zip ESCAPE '!' OR c.uid_number LIKE :vat ESCAPE '!' OR c.email LIKE :email ESCAPE '!')
            ORDER BY c.name,c.id LIMIT 20");
        $statement->execute($filter['params']+[':customer_tenant'=>$tenant,':name'=>$needle,':number'=>$needle,':city'=>$needle,':zip'=>$needle,':vat'=>$needle,':email'=>$needle]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function customer(int $actor,int $tenant,int $customer): array
    {
        if(!$this->allowed($actor,$tenant))throw new DomainException('Kein Schreibrecht für Leads.');
        $statement=$this->pdo->prepare('SELECT c.id,c.name,c.main_customer_number AS number FROM customers c JOIN customer_tenant_relations cr ON cr.customer_id=c.id WHERE cr.tenant_id=? AND c.id=? AND (cr.status IS NULL OR cr.status<>"archived")');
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
        if(!$row || $row['source']!=='tenant_manual' || $row['lead_type_code']!=='request' || $row['status_code']!=='open') {
            throw new DomainException('Diese Lead-Bearbeitung ist noch nicht freigegeben.');
        }
        foreach(['start_at','end_at','follow_up_at','completed_at','parent_lead_id','source_entry_id','metadata_json','is_teams_meeting','teams_join_url','teams_online_meeting_id'] as $field) {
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

    public function save(int $actor,int $tenant,int $id,int $customer,int $offer,string $expected,string $request,string $subject,string $description): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Ungültiger Formularbezug.');
        $subject=trim($subject);$description=trim(str_replace(["\r\n","\r"],"\n",$description));
        foreach([$subject,$description] as $text) {
            if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Text.');
        }
        if($subject===''||mb_strlen($subject)>255||mb_strlen($description)>10000)throw new InvalidArgumentException('Betreff: 1 bis 255 Zeichen; Beschreibung: maximal 10.000 Zeichen.');
        if($id<0||$customer<1||$offer<0)throw new InvalidArgumentException('Ungültige Zuordnung.');
        $payload=json_encode(['id'=>$id,'customer'=>$customer,'offer'=>$offer,'expected'=>$expected,'subject'=>$subject,'description'=>$description],JSON_THROW_ON_ERROR);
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
            $statement=$this->pdo->prepare('INSERT INTO tenant_lead_write_audit(tenant_id,lead_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,?,?,?)');
            $statement->execute([$tenant,$id,$actor,$request,$row?'edit':'create',$row?json_encode(['subject'=>$row['subject'],'description'=>$row['description']],JSON_THROW_ON_ERROR):null,$payload]);
            $this->pdo->commit();return $id;
        } catch(Throwable $error) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }
    }
}
