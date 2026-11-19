<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;

final class TenantLeadPeople
{
    public function __construct(private PDO $pdo) {}

    public function search(int $actor,int $tenant,string $kind,int $customer,string $query='',int $id=0): array
    {
        if (!in_array($kind,['responsible','contact'],true) || mb_strlen($query)>120 || $id<0) throw new InvalidArgumentException('Ungültige Personensuche.');
        $writer=new TenantLeadWriter($this->pdo);
        if (!$writer->allowed($actor,$tenant)) throw new DomainException('Kein Schreibrecht für Leads.');
        $needle='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        if ($kind==='responsible') {
            $scope=TenantScopeReadFilter::forUser(0,$tenant,'leads','candidate_');
            $where=str_replace(':candidate_actor','person.id',$scope['where']);
            unset($scope['params'][':candidate_actor']);
            // person is distinct from the predicate's internal users alias.
            $sql="SELECT person.id,person.name,person.email AS subline FROM users person WHERE $where AND CONCAT_WS(' ',person.name,person.email) LIKE :q ESCAPE '!'";
            $params=$scope['params']+[':q'=>$needle];
            if ($id) {$sql.=' AND person.id=:id';$params[':id']=$id;}
            $sql.=' ORDER BY person.name,person.id LIMIT 20';
        } else {
            $writer->customer($actor,$tenant,$customer);
            $sql="SELECT cc.id,TRIM(CONCAT_WS(' ',cc.first_name,cc.last_name)) AS name,CONCAT_WS(' · ',NULLIF(cc.email,''),NULLIF(cc.phone,''),NULLIF(cc.mobile,'')) AS subline FROM customer_contacts cc WHERE cc.customer_id=:customer AND (cc.status IS NULL OR cc.status='' OR cc.status='active') AND CONCAT_WS(' ',cc.first_name,cc.last_name,cc.email,cc.phone,cc.mobile) LIKE :q ESCAPE '!'";
            $params=[':customer'=>$customer,':q'=>$needle];
            if ($id) {$sql.=' AND cc.id=:id';$params[':id']=$id;}
            // Funktionspostfächer nicht in der Lead-Kontaktauswahl (Nutzerauftrag 19.11.2026); gespeicherte Zuordnungen (id) bleiben ladbar.
            else $sql.=\App\Services\CustomerContactFunctionMailbox::selectionFilterSql($this->pdo,'cc');
            $sql.=' ORDER BY cc.last_name,cc.first_name,cc.id LIMIT 20';
        }
        $stmt=$this->pdo->prepare($sql);$stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Weitere Ansprechpartner (16.11.2026): aktive Kontakte des Unternehmens, eine Abfrage. */
    public function validateAdditional(int $actor,int $tenant,int $customer,array $ids): void
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));
        if(!$ids)return;
        (new TenantLeadWriter($this->pdo))->customer($actor,$tenant,$customer);
        $stmt=$this->pdo->prepare("SELECT COUNT(*) FROM customer_contacts cc WHERE cc.customer_id=? AND (cc.status IS NULL OR cc.status='' OR cc.status='active') AND cc.id IN (".implode(',',array_fill(0,count($ids),'?')).')');
        $stmt->execute([$customer,...$ids]);
        if((int)$stmt->fetchColumn()!==count($ids))throw new DomainException('Ein weiterer Ansprechpartner ist für dieses Unternehmen nicht verfügbar.');
    }

    public function validate(int $actor,int $tenant,int $customer,array $data): void
    {
        if (!$this->search($actor,$tenant,'responsible',$customer,'',(int)$data['responsible_user_id'])) throw new DomainException('Zuständige Person ist für diesen Mandanten nicht verfügbar.');
        if ($data['customer_contact_id'] && !$this->search($actor,$tenant,'contact',$customer,'',(int)$data['customer_contact_id'])) throw new DomainException('Ansprechpartner ist für dieses Unternehmen nicht verfügbar.');
    }
}
