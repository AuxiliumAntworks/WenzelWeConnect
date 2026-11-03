<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/** Existing livesearch result contract, within the explicit document workspace. */
final class TenantCustomerDocumentLookup
{
    public function __construct(private readonly PDO $pdo) {}
    public function search(array $context,string $kind,string $text,int $customer=0): array
    {
        if (mb_strlen($text)>200 || !in_array($kind,['customer','contact','offer'],true)) throw new \InvalidArgumentException('Ungültige Dokumentauswahl.');
        $pdo=$this->pdo;$actor=$context['actor'];$tenant=$context['tenant'];
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
        try {
            $scope=TenantScopeReadFilter::forUser($actor,$tenant,'customers','lookup_');$where=[$scope['where']];$params=$scope['params'];
            if ($customer) {(new TenantCustomerDocumentAccess($pdo))->customer($actor,$tenant,$customer);$where[]='c.id=:customer';$params[':customer']=$customer;}
            if ($kind==='offer') {
                if (!$customer) {$pdo->commit();return [];}
                $view=OfferReadFilter::forAction($actor,$tenant,'action.offers.view','lookup_offer_');$where=[...$where,...$view['where'],'o.hidden_at IS NULL'];$params+=$view['params'];
                $from='offers o JOIN customers c ON c.id=o.customer_id';$select='o.id,o.customer_id,o.offer_company_id,o.offer_number,o.title,o.project_name,o.status,o.offer_date';$fields=['o.offer_number','o.title','o.project_name'];$order='COALESCE(o.offer_date,o.created_at) DESC,o.id DESC';$limit=30;
            } elseif ($kind==='contact') {
                if (!$customer && mb_strlen($text)<2) {$pdo->commit();return [];}
                $from='customer_contacts cc JOIN customers c ON c.id=cc.customer_id';$select='cc.id,cc.customer_id,c.name customer_name,c.main_customer_number customer_number,c.city customer_city,c.zip customer_zip';$fields=['c.name','c.main_customer_number','c.city'];
                foreach (['title','first_name','last_name','position','department','email','phone','mobile','status','is_primary','is_offer_contact'] as $column) {
                    if (DatabaseSchema::cachedHasColumn($pdo,'customer_contacts',$column)) {$select.=',cc.'.$column;$fields[]='cc.'.$column;}else $select.=',\'\' AS '.$column;
                }
                // Defaults of the current tenant; the legacy owner keeps its authoritative customers columns until B-II-b.
                if ($tenant===TenantLegacyOwner::id($pdo)) foreach (['default_processor_contact_id','default_sales_contact_id'] as $column) $select.=DatabaseSchema::cachedHasColumn($pdo,'customers',$column)?',c.'.$column:',0 AS '.$column;
                else {$from.=' LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=:relation_tenant';$params[':relation_tenant']=$tenant;$select.=',cr.default_processor_contact_id,cr.default_sales_contact_id';}
                if (DatabaseSchema::cachedHasColumn($pdo,'customer_contacts','customer_address_id')) {$select.=',cc.customer_address_id,ca.label branch_label';$from.=' LEFT JOIN customer_addresses ca ON ca.id=cc.customer_address_id AND ca.customer_id=cc.customer_id AND ca.address_type="branch"';}
                if (DatabaseSchema::cachedHasColumn($pdo,'customer_contacts','status')) $where[]='(cc.status IS NULL OR cc.status="" OR cc.status="active")';
                $order='cc.last_name,cc.first_name,cc.id';$limit=20;
            } else {
                $from='customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=:relation_tenant';$params[':relation_tenant']=$tenant;
                $select='c.id,c.name,c.main_customer_number,c.city,c.zip';$fields=['c.name','c.main_customer_number','c.city','c.zip','c.email'];
                if (DatabaseSchema::cachedHasColumn($pdo,'customers','uid_number')) $fields[]='c.uid_number';
                $where[]='(cr.status IS NULL OR cr.status<>"archived")';$order='c.name,c.id';$limit=20;
            }
            foreach (preg_split('/[\s,]+/u',trim($text),-1,PREG_SPLIT_NO_EMPTY)?:[] as $index=>$term) {
                $parts=[];foreach ($fields as $n=>$field) {$key=':term_'.$index.'_'.$n;$parts[]=$field.' LIKE '.$key;$params[$key]='%'.$term.'%';}$where[]='('.implode(' OR ',$parts).')';
            }
            $q=$pdo->prepare('SELECT '.$select.' FROM '.$from.' WHERE '.implode(' AND ',$where).' ORDER BY '.$order.' LIMIT '.$limit);$q->execute($params);$items=[];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($kind==='offer') $item=['id'=>(int)$row['id'],'customer_id'=>(int)$row['customer_id'],'offer_company_id'=>(int)$row['offer_company_id'],'name'=>implode(' · ',array_filter([$row['offer_number'],$row['title']])),'number'=>(string)$row['offer_number'],'title'=>(string)$row['title'],'project'=>(string)$row['project_name'],'status'=>(string)$row['status'],'date'=>(string)$row['offer_date']];
                elseif ($kind==='contact') $item=$this->contact($row,$customer);
                else {$place=trim((string)$row['zip'].' '.(string)$row['city']);$item=['id'=>(int)$row['id'],'name'=>$row['name'],'number'=>$row['main_customer_number'],'city'=>$row['city'],'place'=>$place,'subline'=>implode(' · ',array_filter([$row['main_customer_number'],$place]))];}
                $items[]=$item;
            }
            $pdo->commit();return $items;
        } catch (Throwable $error) {if ($pdo->inTransaction()) $pdo->rollBack();throw $error;}
    }
    private function contact(array $row,int $customer): array
    {
        $name=\App\Services\PersonNameService::listLabel($row);$email=trim((string)$row['email']);
        if ($name==='') $name=$email!==''?$email:'Kontakt #'.(int)$row['id'];
        $role=implode(' · ',array_filter([trim((string)$row['position']),trim((string)$row['department'])]));
        $phone=trim((string)$row['mobile'])?:trim((string)$row['phone']);$branch=trim((string)($row['branch_label']??''));
        $meta=array_filter([$role,$branch!==''?'Niederlassung: '.$branch:'',$email,$phone,$customer<=0?$row['customer_name']:'']);
        return ['id'=>(int)$row['id'],'customer_id'=>(int)$row['customer_id'],'customer_address_id'=>(int)($row['customer_address_id']??0),'branch_label'=>$branch,
            'customer_name'=>$row['customer_name'],'customer_number'=>$row['customer_number'],'customer_city'=>$row['customer_city'],
            'customer_place'=>trim($row['customer_zip'].' '.$row['customer_city']),'customer_internal_note'=>'',
            'default_processor_contact_id'=>(int)$row['default_processor_contact_id'],'default_sales_contact_id'=>(int)$row['default_sales_contact_id'],
            'name'=>$name,'role'=>$role,'email'=>$email,'phone'=>$phone,'subline'=>$meta?implode(' · ',$meta):'Ansprechpartner',
            'is_primary'=>(int)$row['is_primary'],'is_offer_contact'=>(int)$row['is_offer_contact']];
    }

}
