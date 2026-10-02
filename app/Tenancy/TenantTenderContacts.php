<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Ordered customer contacts. The first contact remains the legacy primary contact. */
final class TenantTenderContacts
{
    public function __construct(private PDO $pdo) {}
    public static function ready(PDO $pdo): bool
    {
        try {$pdo->query('SELECT contact_id FROM tenant_tender_customer_contacts LIMIT 0');return true;} catch (\PDOException) {return false;}
    }
    public static function normalize(array $values): array
    {
        if(count($values)>51)throw new \InvalidArgumentException('Maximal 50 Ansprechpartner auswählen.');
        $ids=[];
        foreach($values as $value){
            if($value==='')continue;
            if((!is_string($value)&&!is_int($value))||!preg_match('/^[1-9][0-9]*$/D',(string)$value)||filter_var($value,FILTER_VALIDATE_INT)===false)throw new \InvalidArgumentException('Ungültiger Ansprechpartner.');
            $ids[]=(int)$value;
        }
        $ids=array_values(array_unique($ids));
        if(count($ids)>50)throw new \InvalidArgumentException('Maximal 50 Ansprechpartner auswählen.');
        return $ids;
    }
    public function ids(array $parent): array
    {
        $ids=empty($parent['customer_contact_id'])?[]:[(int)$parent['customer_contact_id']];
        if(self::ready($this->pdo)){
            $s=$this->pdo->prepare('SELECT contact_id FROM tenant_tender_customer_contacts WHERE tenant_id=? AND tender_id=? ORDER BY position,contact_id');
            $s->execute([$parent['tenant_id'],$parent['id']]);$ids=array_merge($ids,array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN)));
        }
        return array_values(array_unique($ids));
    }
    public function listing(int $actor,int $tenant,array $parent): array
    {
        $service=new TenantTenderWorkspace($this->pdo);$service->find($actor,$tenant,(int)$parent['id']);
        $items=[];
        foreach($this->ids($parent) as $id){
            $s=$this->pdo->prepare("SELECT id,TRIM(CONCAT_WS(' ',first_name,last_name)) AS name,CONCAT_WS(' · ',position,department,email,phone,mobile) AS subline,email,status FROM customer_contacts WHERE id=? AND customer_id=?");
            $s->execute([$id,$parent['customer_id']]);$item=$s->fetch(PDO::FETCH_ASSOC);
            $items[]=$item?:['id'=>$id,'name'=>'Bisherigen Ansprechpartner neu auswählen oder entfernen','subline'=>''];
        }
        return $items;
    }
    public function save(int $actor,int $tenant,int $tender,int $customer,array $ids): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Ansprechpartner benötigen eine Transaktion.');
        $service=new TenantTenderWorkspace($this->pdo);$service->requireWrite($actor,$tenant);
        $parent=$service->find($actor,$tenant,$tender,true);
        if((int)$parent['customer_id']!==$customer)throw new \DomainException('Falscher Unternehmensbezug.');
        if(!self::ready($this->pdo))throw new \DomainException('Mehrfachauswahl benötigt Migration 368.');
        foreach($ids as $id)if(!$service->contacts($actor,$tenant,$customer,'',$id))throw new \DomainException('Ansprechpartner gehört nicht zum Unternehmen oder ist inaktiv.');
        $this->pdo->prepare('DELETE FROM tenant_tender_customer_contacts WHERE tenant_id=? AND tender_id=?')->execute([$tenant,$tender]);
        $insert=$this->pdo->prepare('INSERT INTO tenant_tender_customer_contacts(tenant_id,tender_id,contact_id,position) VALUES(?,?,?,?)');
        foreach($ids as $position=>$id)$insert->execute([$tenant,$tender,$id,$position]);
    }
}
