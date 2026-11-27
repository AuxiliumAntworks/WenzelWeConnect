<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use PDO;
use RuntimeException;

/** Shared customer identity plus an explicitly selected tenant's commercial data. */
final class TenantCustomerRelation
{
    public const FIELDS=['status','customer_type','payment_terms_days','invoice_cycle','responsible_user_id','default_processor_contact_id','default_sales_contact_id','internal_note','cas_notes','general_info','financial_data','financial_data_source','financial_data_updated_at','potential_amount','potential_currency','potential_period'];
    public function __construct(private PDO $pdo) {}

    /** Signed writes bind to their verified tenant/revision; read callers may require an explicit URL tenant. */
    public static function context(PDO $pdo, ?int $signedTenant = null, ?string $expectedWorkspace = null, bool $requireExplicitTenant = false, bool $requireWorkspace = true): ?array
    {
        if(!CustomerReadMode::enabled())return null;
        return self::resolveContext($pdo, $signedTenant, $expectedWorkspace, $requireExplicitTenant, $requireWorkspace);
    }

    /** The complete document rollout has its own production switch, independent of offer UI. */
    public static function documentContext(PDO $pdo,?int $signedTenant=null,?string $expectedWorkspace=null): array
    {
        if (!TenantCustomerDocumentMode::enabled()) throw new RuntimeException('Mandanten-Dokumentbetrieb nicht freigegeben.',403);
        return self::resolveContext($pdo,$signedTenant,$expectedWorkspace);
    }

    /** Tender rollout selects a workspace without enabling customer/offer overlays. */
    public static function tenderContext(PDO $pdo): array
    {
        if (!TenantTenderMode::enabled()) throw new RuntimeException('Mandantenfähige Ausschreibungen sind nicht aktiviert.',403);
        return self::resolveContext($pdo);
    }

    private static function resolveContext(PDO $pdo, ?int $signedTenant = null, ?string $expectedWorkspace = null, bool $requireExplicitTenant = false, bool $requireWorkspace = true): array
    {
        $actor=(int)(Auth::user()['id']??0);
        $workspace=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
        $current=(int)($workspace['current']['id']??0);
        if ($signedTenant !== null) {
            if (!$current) throw new RuntimeException('Bitte zuerst einen freigegebenen Arbeitsmandanten wählen.',403);
            if ($signedTenant !== $current || ($expectedWorkspace !== null && !hash_equals($workspace['revision'], $expectedWorkspace))) {
                throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            }
            $tenant=$current;$name=$workspace['current']['name'];
        } else {
            $requested=isset($_GET['tenant'])?filter_var($_GET['tenant'],FILTER_VALIDATE_INT):($requireExplicitTenant?0:$current);
            if ($requireExplicitTenant && $requireWorkspace && $requested && $current && $requested !== $current) {
                (new TenantAccess($pdo))->requireForUser($actor,$requested);
                throw new PermissionConflict('Diese Seite gehört zu einem anderen Arbeitsmandanten.');
            }
            if (!$requested || ($requireWorkspace && (!$current || $requested !== $current))) {
                throw new RuntimeException('Bitte den passenden Arbeitsmandanten wählen.',403);
            }
            $tenant=$requested;
            // Preserve the standalone read pilot when workspace UI is disabled.
            $verified=$requireWorkspace?$workspace['current']:(new TenantAccess($pdo))->requireForUser($actor,$tenant);
            $name=$verified['name'];
        }
        return ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace['revision'],'name'=>$name];
    }

    /** Shared customer existence only; callers must independently enforce the record tenant and rights. */
    public static function belongsToRow(string $alias): string
    {
        if (!preg_match('/^[a-z_]+$/D', $alias)) throw new \InvalidArgumentException('Invalid SQL alias');
        return "EXISTS(SELECT 1 FROM customers scope_customer WHERE scope_customer.id=$alias.customer_id)";
    }

    public function overlayMany(array $customers, int $tenant): array
    {
        $ids=array_values(array_unique(array_map(static fn(array $row): int => (int)$row['id'], $customers)));
        $relations=[];
        foreach(array_chunk($ids,500) as $chunk) {
            $s=$this->pdo->prepare('SELECT * FROM customer_tenant_relations WHERE tenant_id=? AND customer_id IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
            $s->execute([$tenant,...$chunk]);
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$relations[(int)$row['customer_id']]=$row;
        }
        foreach($customers as &$customer) {
            $relation=$relations[(int)$customer['id']]??null;
            foreach(self::FIELDS as $field)$customer[$field]=$relation[$field]??null;
            $customer['tenant_relation_exists']=$relation!==null;
        }
        unset($customer);
        return $customers;
    }

    public static function projection(string $alias='cr'): string
    {
        if(!preg_match('/^[a-z_]+$/D',$alias))throw new \InvalidArgumentException('Invalid SQL alias');
        return implode(',',array_map(static fn($field)=>$alias.'.'.$field.' AS '.$field,self::FIELDS));
    }

    public function row(int $tenant,int $customer): ?array
    {
        $s=$this->pdo->prepare('SELECT * FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=?');$s->execute([$tenant,$customer]);
        return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public function overlay(array $customer,int $tenant): array
    {
        return $this->overlayMany([$customer],$tenant)[0];
    }

    public function tiers(int $tenant,int $customer): array
    {
        $s=$this->pdo->prepare('SELECT days,discount_percent FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=? ORDER BY sort_order');$s->execute([$tenant,$customer]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function version(int $tenant,int $customer,bool $lock=false): string
    {
        if(!$customer)return '';
        $s=$this->pdo->prepare('SELECT * FROM customers WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$customer]);$shared=$s->fetch(PDO::FETCH_ASSOC);
        if(!$shared)throw new RuntimeException('Kunde nicht gefunden.',404);
        return hash('sha256',json_encode([$shared,$this->row($tenant,$customer),$this->tiers($tenant,$customer)],JSON_THROW_ON_ERROR));
    }

    public function checkWrite(array $context,int $customer): void
    {
        (new TenantAccess($this->pdo))->requireForUser($context['actor'],$context['tenant']);
        $s=$this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');$s->execute([$context['tenant']]);
        if((int)$s->fetchColumn()!==1)throw new RuntimeException('Arbeitsbereich nicht freigegeben.',403);
        if(!hash_equals($this->version($context['tenant'],$customer,true),$context['expected']))throw new RuntimeException('Kunde oder Mandantenbeziehung wurde inzwischen geändert. Bitte neu laden.',409);
    }

    public function contactOptions(int $tenant,string $role): array
    {
        $s=$this->pdo->prepare('SELECT contact_id FROM tenant_internal_contacts WHERE tenant_id=?');$s->execute([$tenant]);$allowed=array_flip($s->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_filter(\App\Services\OfferContactRoleService::options($this->pdo,$role,$tenant),static fn($row)=>isset($allowed[$row['id']])));
    }

    public function save(array $context,int $customer,array $data,array $tiers): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Customer relation write requires a transaction');
        $tenant=$context['tenant'];$before=$this->row($tenant,$customer);$oldTiers=$this->tiers($tenant,$customer);
        if(!in_array($data['status']??null,['active','inactive','blocked','archived'],true))throw new RuntimeException('Ungültiger Kundenstatus.');
        foreach(['default_processor_contact_id'=>'processor','default_sales_contact_id'=>'sales'] as $field=>$role) {
            if(!array_key_exists($field,$data))continue;
            $id=(int)$data[$field];
            if($id && !in_array($id,array_map(static fn($row)=>(int)$row['id'],$this->contactOptions($tenant,$role)),true)
                && $id!==(int)($before[$field]??0))throw new RuntimeException('Betreuung gehört nicht zum gewählten Mandanten.');
        }
        $values=array_intersect_key($data,array_flip(self::FIELDS));
        // Potential is a prepared nullable field, not an inferred amount or an editable input yet.
        unset($values['potential_amount'],$values['potential_currency'],$values['potential_period']);
        $values['customer_type']=$before['customer_type']??'customer';
        $values['responsible_user_id']=$before['responsible_user_id']??null;
        if($before) {
            $sets=[];$params=[];foreach($values as $field=>$value){$sets[]=$field.'=?';$params[]=$value;}
            $params[]=$context['actor'];$params[]=$tenant;$params[]=$customer;
            $this->pdo->prepare('UPDATE customer_tenant_relations SET '.implode(',',$sets).',updated_by=?,updated_at=NOW(),revision=revision+1 WHERE tenant_id=? AND customer_id=?')->execute($params);
        } else {
            $values=['tenant_id'=>$tenant,'customer_id'=>$customer]+$values+['created_by'=>$context['actor'],'updated_by'=>$context['actor']];
            $this->pdo->prepare('INSERT INTO customer_tenant_relations('.implode(',',array_keys($values)).') VALUES('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
        }
        TenantLegacyCustomerMirror::reverse($this->pdo,$tenant,[$customer]);
        $this->pdo->prepare('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=?')->execute([$tenant,$customer]);
        $s=$this->pdo->prepare('INSERT INTO customer_tenant_discount_tiers VALUES(?,?,?,?,?)');
        foreach($tiers as $i=>$tier)$s->execute([$tenant,$customer,($i+1)*10,$tier['days'],$tier['discount_percent']]);
        $s=$this->pdo->prepare('INSERT INTO customer_tenant_audit(tenant_id,customer_id,actor_id,before_values,after_values) VALUES(?,?,?,?,?)');
        $s->execute([$tenant,$customer,$context['actor'],json_encode([$before,$oldTiers],JSON_THROW_ON_ERROR),json_encode([$this->row($tenant,$customer),$tiers],JSON_THROW_ON_ERROR)]);
    }
}
