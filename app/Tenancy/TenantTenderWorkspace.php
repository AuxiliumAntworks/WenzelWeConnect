<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Explicit tenant authority for the tender register and its manual editing workflow. */
final class TenantTenderWorkspace
{
    private const WORKFLOW_LOCKED_STATUSES=['approval','done','submitted','won','lost','not_offered'];
    public const FIELDS=['title','description','status_code','priority_code','submission_deadline','customer_contact_id','category_code'];
    public function __construct(private PDO $pdo) {}
    public function allowed(int $actor,int $tenant,int $minimum=2): bool
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','',$minimum);
        $s=$this->pdo->prepare('SELECT '.$scope['where']);$s->execute($scope['params']);
        return (bool)$s->fetchColumn();
    }
    public function requireWrite(int $actor,int $tenant): void
    {
        if(!$this->allowed($actor,$tenant,3))throw new DomainException('Kein Schreibrecht für Ausschreibungen.');
    }
    public function find(int $actor,int $tenant,int $id,bool $lock=false,bool $includeTrashed=false): array
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders');
        $s=$this->pdo->prepare('SELECT t.id,t.tenant_id,t.customer_id,t.customer_contact_id,t.title,t.description,t.status_code,t.priority_code,t.submission_deadline,t.category_code,t.updated_at FROM tenders t WHERE t.id=:id AND t.tenant_id=:tenant AND '.$scope['where'].' AND '.($includeTrashed?'1=1':TenantTenderTrash::activeSql($this->pdo)).($lock?' FOR UPDATE':''));
        $s->execute([':id'=>$id,':tenant'=>$tenant]+$scope['params']);
        $row=$s->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Ausschreibung nicht verfügbar.');
        $trashRevision=TenantTenderTrash::revision($this->pdo,$id);
        if($trashRevision>0)$row['_trash_revision']=$trashRevision;
        $contacts=(new TenantTenderContacts($this->pdo))->ids($row);
        if(count($contacts)>1)$row['customer_contact_ids']=$contacts;return $row;
    }
    public static function version(array $row): string {return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));}
    public function page(int $actor,int $tenant,string $query='',int $page=1,int $customer=0,int $tender=0): array
    {
        if(!$this->allowed($actor,$tenant))throw new DomainException('Kein Leserecht für Ausschreibungen.');
        if(mb_strlen($query)>120||$page<1||$page>100000||$customer<0||$tender<0)throw new InvalidArgumentException('Ungültige Suche.');
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders');
        $where=TenantTenderTrash::activeSql($this->pdo)." AND t.tenant_id=:tenant AND ".$scope['where']." AND CONCAT_WS(' ',t.title,c.name) LIKE :q ESCAPE '!'";
        $params=[':tenant'=>$tenant,':q'=>'%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%']+$scope['params'];
        if($customer){$where.=' AND t.customer_id=:customer';$params[':customer']=$customer;}
        if($tender){$where.=' AND t.id=:tender';$params[':tender']=$tender;}
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM tenders t JOIN customers c ON c.id=t.customer_id WHERE '.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT t.id,t.title,t.status_code,t.submission_deadline,c.name AS customer_name FROM tenders t JOIN customers c ON c.id=t.customer_id WHERE '.$where.' ORDER BY t.id DESC LIMIT 25 OFFSET '.(($page-1)*25));$s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function customer(int $actor,int $tenant,int $id): array
    {
        if(!$this->allowed($actor,$tenant))throw new DomainException('Kein Leserecht für Ausschreibungen.');
        $s=$this->pdo->prepare('SELECT id,name,main_customer_number AS number FROM customers WHERE id=?');$s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Unternehmen nicht verfügbar.');
    }
    public function customers(int $actor,int $tenant,string $query): array
    {
        $this->requireWrite($actor,$tenant);
        if(mb_strlen($query)>120)throw new InvalidArgumentException('Suchtext zu lang.');
        $s=$this->pdo->prepare("SELECT id,name,main_customer_number AS number,city,zip FROM customers WHERE CONCAT_WS(' ',name,main_customer_number,city,zip) LIKE ? ESCAPE '!' ORDER BY name,id LIMIT 20");
        $s->execute(['%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%']);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function contacts(int $actor,int $tenant,int $customer,string $query='',int $id=0): array
    {
        $this->customer($actor,$tenant,$customer);
        if(mb_strlen($query)>120||$id<0)throw new InvalidArgumentException('Ungültige Suche.');
        $s=$this->pdo->prepare("SELECT id,TRIM(CONCAT_WS(' ',first_name,last_name)) AS name,CONCAT_WS(' · ',position,department,email,phone,mobile) AS subline,email FROM customer_contacts WHERE customer_id=? AND (status IS NULL OR status='' OR status='active') AND CONCAT_WS(' ',first_name,last_name,position,department,email,phone,mobile) LIKE ? ESCAPE '!'".($id?' AND id=?':'').' ORDER BY last_name,first_name,id LIMIT 20');
        $s->execute([$customer,'%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%',...($id?[$id]:[])]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function workflowLocked(string $status): bool {return in_array($status,self::WORKFLOW_LOCKED_STATUSES,true);}
    public function statuses(bool $editable=true): array
    {
        $s=$this->pdo->query('SELECT code,name FROM tender_statuses WHERE is_active=1 ORDER BY sort_order,id');
        $statuses=$s->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach(\App\Services\TenderCatalogService::statusDefaults() as $code=>$definition)if(!isset($statuses[$code]))$statuses[$code]=$definition['name'];
        // These states require a completed approval, submission or result workflow.
        return $editable?array_diff_key($statuses,array_flip(array_diff(self::WORKFLOW_LOCKED_STATUSES,['not_offered']))):$statuses;
    }
    public function save(int $actor,int $tenant,int $id,int $customer,string $expected,string $request,array $input,?array $portalInput=null,string $portalExpected='',?array $contactIds=null,?string $processorId=null,string $processorExpected='',?array $submissionInput=null,string $submissionExpected='',string $statusReason=''): int
    {
        if($id<0||$customer<1||!preg_match('/^[a-f0-9]{32}$/D',$request)||array_diff(array_keys($input),self::FIELDS))throw new InvalidArgumentException('Ungültiges Formular.');
        if($submissionInput!==null){
            TenantTenderSubmissionPreference::normalize($submissionInput);
            if(!TenantTenderSubmissionPreference::ready($this->pdo))throw new \DomainException('Abgabeangaben benötigen Migration 372.');
            if(in_array($submissionInput['submission_type']??'',['mail','other'],true))$portalInput=null;
        }
        $data=[];
        foreach(self::FIELDS as $field){$value=$input[$field]??'';if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value))throw new InvalidArgumentException('Ungültiger Feldwert.');$data[$field]=trim($value);}
        if($data['title']===''||mb_strlen($data['title'])>255||mb_strlen($data['description'])>10000)throw new InvalidArgumentException('Titel: 1 bis 255 Zeichen; Beschreibung: maximal 10.000 Zeichen.');
        if(!in_array($data['priority_code'],['low','normal','high','urgent'],true))throw new InvalidArgumentException('Ungültige Priorität.');
        if(!preg_match('/^\d+$/D',$data['customer_contact_id']))throw new InvalidArgumentException('Ungültiger Ansprechpartner.');
        $data['customer_contact_id']=(int)$data['customer_contact_id']?:null;
        if($data['submission_deadline']!==''){
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$data['submission_deadline'],new \DateTimeZone('Europe/Vienna'));
            if(!$date||$date->format('Y-m-d\TH:i')!==$data['submission_deadline'])throw new InvalidArgumentException('Ungültige Einreichfrist.');
            $data['submission_deadline']=$date->format('Y-m-d H:i:s');
        }else $data['submission_deadline']=null;
        $contactIds=$contactIds===null?null:TenantTenderContacts::normalize($contactIds);
        if($contactIds!==null)$data['customer_contact_id']=$contactIds[0]??null;
        $statusReason=$data['status_code']==='not_offered'?TenantTenderParticipation::notOfferedReason($statusReason):'';
        $payload=json_encode([$id,$customer,$expected,$data,...($submissionInput!==null?[$submissionInput,$submissionExpected]:[]),...($processorId!==null?[$processorId,$processorExpected]:[]),...($contactIds!==null?[$contactIds]:[]),...($portalInput!==null?[(new TenantTenderPortalLink($this->pdo))->fingerprint($portalInput),$portalExpected]:[]),...($statusReason!==''?[$statusReason]:[])],JSON_THROW_ON_ERROR);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->requireWrite($actor,$tenant);$this->customer($actor,$tenant,$customer);
            if($data['customer_contact_id']&&!$this->contacts($actor,$tenant,$customer,'',$data['customer_contact_id']))throw new DomainException('Ansprechpartner gehört nicht zum gewählten Unternehmen oder ist inaktiv.');
            $row=$id?$this->find($actor,$tenant,$id,true):null;
            $s=$this->pdo->prepare('SELECT tender_id,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if($prior['new_data']!==$payload)throw new PermissionConflict('Dieses Formular wurde bereits anders gespeichert.');$this->find($actor,$tenant,(int)$prior['tender_id']);$this->pdo->commit();return (int)$prior['tender_id'];}
            if($row&&self::workflowLocked((string)$row['status_code']))throw new \DomainException('Dieser Stand benötigt den Freigabe-, Abgabe- oder Ergebnisablauf und ist hier nicht bearbeitbar.');
            if($row&&(!hash_equals(self::version($row),$expected)))throw new PermissionConflict('Die Ausschreibung wurde inzwischen geändert. Bitte neu laden.');
            if(!$row&&$expected!=='')throw new InvalidArgumentException('Ungültiger Anlagebezug.');
            if(!isset($this->statuses()[$data['status_code']])&&(!$row||$data['status_code']!==$row['status_code']))throw new InvalidArgumentException('Dieser Status muss über den zugehörigen Fachablauf gesetzt werden oder ist inaktiv.');
            \App\Services\TenderCategoryService::rows($this->pdo,true);
            $data['category_code']=\App\Services\TenderCategoryService::assignment($data['category_code'],$row['category_code']??null,$this->pdo);
            if($row&&(int)$row['customer_id']!==$customer&&count((new TenantTenderCustomerRound($this->pdo))->series($actor,$tenant,$id)['rows'])>1)throw new DomainException('Verknüpfte Kundenrunden müssen beim selben Unternehmen bleiben.');
            if($row){
                $sets=implode(',',array_map(static fn($field)=>$field.'=?',self::FIELDS));
                $s=$this->pdo->prepare('UPDATE tenders SET customer_id=?,'.$sets.',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?');$s->execute([$customer,...array_values($data),$actor,$tenant,$id]);
            }else{
                $s=$this->pdo->prepare('INSERT INTO tenders(tenant_id,customer_id,'.implode(',',self::FIELDS).',owner_user_id,created_by,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())');
                $s->execute([$tenant,$customer,...array_values($data),$actor,$actor,$actor]);
                $id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable('tenders'):$this->pdo->lastInsertId());
                if(!$id)throw new \RuntimeException('Anlage konnte nicht verifiziert werden.');
            }
            if($processorId!==null)(new TenantTenderProcessor($this->pdo))->save($actor,$tenant,$id,$processorId,$processorExpected,!$row);
            if($contactIds!==null)(new TenantTenderContacts($this->pdo))->save($actor,$tenant,$id,$customer,$contactIds);
            elseif($row&&(int)$row['customer_id']!==$customer)throw new DomainException('Bei Unternehmenswechsel Ansprechpartner erneut auswählen.');
            if($row&&(int)$row['customer_id']!==$customer&&$submissionInput!==null){
                $submissionInput['submission_email']=$submissionInput['submission_email']??'';
                if($portalInput===null&&TenantTenderPortalLink::ready($this->pdo))$portalInput=['portal_id'=>'0','tender_link'=>'','portal_username'=>'','portal_password'=>'','clear_portal_password'=>'1'];
            }
            if($row&&(int)$row['customer_id']!==$customer&&$portalInput===null&&TenantTenderPortalLink::ready($this->pdo))throw new DomainException('Bei Unternehmenswechsel Portalzuordnung erneut prüfen.');
            if($portalInput!==null)(new TenantTenderPortalLink($this->pdo))->save($actor,$tenant,$id,$portalExpected,$portalInput,!$row);
            if($submissionInput!==null)(new TenantTenderSubmissionPreference($this->pdo))->save($actor,$tenant,$id,$submissionExpected,$submissionInput);
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,?,?,?)');
            $s->execute([$tenant,$id,$actor,$request,$row?'edit':'create',$row?json_encode($row,JSON_THROW_ON_ERROR):null,$payload]);
            if($data['status_code']==='not_offered')(new TenantTenderParticipation($this->pdo))->stopInTransaction($actor,$tenant,$id,substr(hash('sha256',$request.':participation'),0,32),$row??[],['expected'=>$expected,'reason'=>$statusReason]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
