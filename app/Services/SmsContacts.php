<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DomainException;
use InvalidArgumentException;

final class SmsContacts
{
    public function __construct(private readonly PDO $pdo) {}
    /** Preserve unambiguous international grouping in the stored snapshot. No country inference. */
    public static function mobile(string $raw):string
    {
        $value=trim($raw);
        if(str_starts_with($value,'00'))$value='+'.substr($value,2);
        if(!preg_match('/\A\+[1-9][0-9 ]{5,30}\z/D',$value))throw new InvalidArgumentException('Die Mobilnummer des Kontakts muss eine eindeutige Landesvorwahl enthalten, z. B. +43 664 1234567.');
        $digits=str_replace(' ','',$value);
        if(!preg_match('/\A\+[1-9][0-9]{6,14}\z/D',$digits))throw new InvalidArgumentException('Ungültige internationale Mobilnummer im Kontakt.');
        return preg_replace('/ +/',' ',$value);
    }
    private function customerAccess(int $actor,int $tenant,bool $lock): void
    {
        (new SmsAccess($this->pdo))->requireSend($actor,$tenant,$lock);
        // Customer identities are shared; keep the existing customer-read permission.
        if(\App\Auth\SysadminAccess::allows($this->pdo,$actor,$lock))return;
        $s=$this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=ur.role_id LEFT JOIN permissions p ON p.id=rp.permission_id
            WHERE u.id=? AND u.status='active' AND (p.code='customers.view' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".($lock?' FOR UPDATE':''));
        $s->execute([$actor]);if(!$s->fetchColumn())throw new DomainException('Keine Berechtigung zum Lesen der Kundenkontakte.');
    }
    public function companies(int $actor,int $tenant,string $query):array
    {
        $this->customerAccess($actor,$tenant,false);
        if(mb_strlen($query)>200)throw new InvalidArgumentException('Suchtext zu lang.');
        if($this->hasTenantCustomerData())return (new \App\Tenancy\TenantCustomerSearch($this->pdo))->search($tenant,$query);
        $items=(new CustomerLiveSearchService())->search($this->pdo,$query);
        // SMS only needs shared identities, never another tenant's legacy defaults.
        foreach($items as &$item){$item['default_processor_contact_id']=0;$item['default_sales_contact_id']=0;}
        return $items;
    }
    public function search(int $actor,int $tenant,int $customer,string $query,int $id=0,bool $lock=false):array
    {
        $this->customerAccess($actor,$tenant,$lock);
        if($customer<=0)return [];
        if(mb_strlen($query)>200)throw new InvalidArgumentException('Suchtext zu lang.');
        $tenantData=$this->hasTenantCustomerData();
        $source=new \App\Tenancy\TenantCustomerQuerySource($tenantData?$tenant:null);
        $status=$tenantData||\App\Core\DatabaseSchema::hasColumn($this->pdo,'customers','status')
            ? "COALESCE(".$source->field('status').",'active') NOT IN ('blocked','archived')" : '1=1';
        $sql="SELECT cc.id,cc.customer_id,TRIM(CONCAT_WS(' ',cc.first_name,cc.last_name)) name,cc.mobile,cc.email,c.name company
            FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id
            ".$source->join()."
            WHERE c.id=? AND cc.status='active' AND ".$status;
        $params=[$customer];
        if($id>0){$sql.=' AND cc.id=?';$params[]=$id;}
        else{
            $sql.=" AND CONCAT_WS(' ',cc.first_name,cc.last_name,cc.email,cc.mobile,cc.phone,cc.position) LIKE ? ESCAPE '!'";
            $params[]='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        $s=$this->pdo->prepare($sql.' ORDER BY cc.last_name,cc.first_name,cc.id LIMIT 30'.($lock?' FOR UPDATE':''));
        $s->execute($params);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row){
            $row['id']=(int)$row['id'];$row['customer_id']=(int)$row['customer_id'];
            $row['subline']=implode(' · ',array_filter([$row['company'],$row['mobile']?:'Keine Mobilnummer',$row['email']]));
            $row['identity']=hash('sha256',json_encode([$row['id'],$row['customer_id'],$row['name'],$row['mobile']],JSON_THROW_ON_ERROR));
        }
        return $rows;
    }
    /** SMS is independent of the customer/offer rollout; metadata errors must not bypass its restrictions. */
    private function hasTenantCustomerData():bool
    {
        $s=$this->pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $s->execute(['customer_tenant_relations']);
        if($s->fetchColumn())return true;
        if(\App\Tenancy\OfferReadMode::enabled())throw new DomainException('Die mandantenbezogenen Kundendaten sind noch nicht eingerichtet.');
        return false;
    }
    public function requireContact(int $actor,int $tenant,int $customer,int $contact,string $identity,bool $lock=false):array
    {
        $r=$this->search($actor,$tenant,$customer,'',$contact,$lock)[0]??null;
        if(!$r||!hash_equals($r['identity'],$identity))throw new DomainException('Kontakt oder Mobilnummer wurde geändert. Bitte den Ansprechpartner erneut auswählen.');
        $r['mobile']=self::mobile((string)$r['mobile']);return $r;
    }
}
