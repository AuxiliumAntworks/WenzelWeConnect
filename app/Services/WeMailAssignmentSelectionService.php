<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use App\Core\DatabaseSchema;
use App\Tenancy\{LeadRecordAccess,LeadRequestContext};

final class WeMailAssignmentSelectionService
{
    private static function customerWhere(PDO $pdo): string
    {
        $where = '1=1';
        $columns = DatabaseSchema::columns($pdo, 'customers');
        if (isset($columns['status'])) { $where .= ' AND (c.status IS NULL OR c.status<>"archived")'; }
        if (isset($columns['deleted_at'])) { $where .= ' AND c.deleted_at IS NULL'; }
        // Further tenant (WeMail, 26.11.2026): customers archived or blocked for the working tenant are not offered,
        // same rule as TenantOfferAccess::customer(); legacy owner and previous path unchanged.
        $context = \App\Tenancy\TenantRequestContext::current();
        if ($context !== null && !$context['legacy_owner'] && DatabaseSchema::tableExists($pdo, 'customer_tenant_relations')) {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM customer_tenant_relations wm_r WHERE wm_r.customer_id=c.id AND wm_r.tenant_id='.(int)$context['tenant']." AND wm_r.status IN ('archived','blocked'))";
        }
        return $where;
    }

    public static function customer(PDO $pdo, int $id): ?array
    {
        if ($id < 1) { return null; }
        $stmt=$pdo->prepare('SELECT c.* FROM customers c WHERE c.id=:id AND '.self::customerWhere($pdo).' LIMIT 1');
        $stmt->execute([':id'=>$id]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::customerItem($row) : null;
    }

    private static function customerItem(array $row): array
    {
        return ['id'=>(int)$row['id'], 'name'=>(string)$row['name'], 'subline'=>implode(' · ',array_filter([
            trim((string)($row['main_customer_number']??'')),
            trim((string)($row['zip']??'').' '.(string)($row['city']??'')),
        ],static fn(string $value):bool=>$value!==''))];
    }

    public static function search(PDO $pdo, string $kind, string $query, int $customerId=0, int $page=1, ?LeadRecordAccess $access=null): array
    {
        if ($kind==='contact') { return ['items'=>self::customer($pdo,$customerId)?LeadMailContactService::options($pdo,$customerId):[], 'more'=>false]; }
        $query=mb_substr(trim($query),0,200,'UTF-8');
        $page=max(1,min(10000,$page));$limit=20;$params=[];
        if ($kind==='customer' && mb_strlen($query,'UTF-8')<2) { return ['items'=>[], 'more'=>false]; }
        if ($kind==='lead' && !self::customer($pdo,$customerId)) { return ['items'=>[], 'more'=>false]; }
        $where=[self::customerWhere($pdo)];
        if ($kind==='lead') {
            $access ??= LeadRequestContext::access($pdo);
            if($access){$filter=$access->filter(true);$where[]=$filter['where'];$params+=$filter['params'];}
            $where[]='l.customer_id=:customer_id';$params[':customer_id']=$customerId;
            if (DatabaseSchema::hasColumn($pdo,'leads','deleted_at')) { $where[]='l.deleted_at IS NULL'; }
            $columns=['l.subject','CAST(l.id AS CHAR)'];
            $select='l.id,l.subject,l.status_code';$from='leads l JOIN customers c ON c.id=l.customer_id';$order='l.updated_at DESC,l.id DESC';
        } else {
            $available=DatabaseSchema::columns($pdo,'customers');$columns=['c.name'];
            foreach(['main_customer_number','city','zip','uid_number','email'] as $column) { if(isset($available[$column])){$columns[]='c.'.$column;} }
            $select='c.*';$from='customers c';$order='c.name,c.id';
        }
        foreach(preg_split('/\s+/u',$query,-1,PREG_SPLIT_NO_EMPTY)?:[] as $i=>$term){
            $parts=[];
            foreach($columns as $j=>$column){$key=':q_'.$i.'_'.$j;$parts[]=$column.' LIKE '.$key;$params[$key]='%'.$term.'%';}
            $where[]='('.implode(' OR ',$parts).')';
        }
        $stmt=$pdo->prepare('SELECT '.$select.' FROM '.$from.' WHERE '.implode(' AND ',$where).' ORDER BY '.$order.' LIMIT '.($limit+1).' OFFSET '.(($page-1)*$limit));
        $stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>array_map(static fn(array $row):array=>$kind==='lead'
            ? ['id'=>(int)$row['id'],'name'=>'#'.(int)$row['id'].' · '.(string)$row['subject'],'subline'=>(string)$row['status_code']]
            : self::customerItem($row),array_slice($rows,0,$limit)), 'more'=>count($rows)>$limit];
    }

    public static function detect(PDO $pdo, array $message, array $mailbox, array $user): ?array
    {
        $addresses=LeadMailContactService::addresses($message,$mailbox,$user);
        $matches=[];
        foreach(array_unique($addresses) as $email){
            $match=LeadMailCustomerService::matchSender($pdo,$email);
            $customer=self::customer($pdo,(int)($match['customer_id']??0));
            if($customer){$matches[$customer['id']]=$customer;}
        }
        return count($matches)===1?array_values($matches)[0]:null;
    }

    public static function validateTarget(PDO $pdo, string $target, int $targetId, int $customerId, ?LeadRecordAccess $access=null): void
    {
        if (!self::customer($pdo,$customerId)) { throw new RuntimeException('Bitte ein verfügbares Unternehmen auswählen.'); }
        if ($target==='customer') {
            if($targetId!==$customerId){throw new RuntimeException('Die Zielzuordnung stimmt nicht mit dem Unternehmen überein.');}
            return;
        }
        $lead=self::lead($pdo,$targetId,$access);
        if(!$lead || (int)$lead['customer_id']!==$customerId){throw new RuntimeException('Bitte einen Lead des ausgewählten Unternehmens auswählen.');}
    }

    private static function lead(PDO $pdo, int $id, ?LeadRecordAccess $access=null): ?array
    {
        if($id<1){return null;}
        $access ??= LeadRequestContext::access($pdo);
        if($access)return $access->requireRecord($id);
        $where=DatabaseSchema::hasColumn($pdo,'leads','deleted_at')?' AND deleted_at IS NULL':'';
        $stmt=$pdo->prepare('SELECT id,customer_id,customer_contact_id,subject FROM leads WHERE id=:id'.$where.' LIMIT 1');$stmt->execute([':id'=>$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function initial(PDO $pdo, array $message, array $mailbox, array $user, string $target, int $targetId, int $customerId, ?int $contactId=null, ?LeadRecordAccess $access=null): array
    {
        $lead=$target==='lead'?self::lead($pdo,$targetId,$access):null;
        if($customerId<1 && $targetId>0){$customerId=$target==='customer'?$targetId:(int)($lead['customer_id']??0);}
        $selectedCustomer=self::customer($pdo,$customerId);
        $matchLabel='';
        if(!$selectedCustomer && $customerId<1 && $targetId<1){
            $selectedCustomer=self::detect($pdo,$message,$mailbox,$user);
            $matchLabel=$selectedCustomer?'Unternehmen anhand der Mail vorgeschlagen. Bitte die Zuordnung prüfen.':'Keine eindeutige Firma zur Mail gefunden. Bitte suchen.';
        }
        $selectedTargetId=$target==='customer'?(int)($selectedCustomer['id']??0):0;
        $selectedLead=null;
        if($lead && (int)$lead['customer_id']===(int)($selectedCustomer['id']??0)){
            $selectedTargetId=(int)$lead['id'];$selectedLead=['id'=>$selectedTargetId,'name'=>'#'.$selectedTargetId.' · '.$lead['subject']];
        }
        $contactAddresses=LeadMailContactService::addresses($message,$mailbox,$user);
        $contactOptions=$target==='lead'?LeadMailContactService::options($pdo,(int)($selectedCustomer['id']??0)):[];
        $suggestedContactId=LeadMailContactService::suggested($contactOptions,$contactAddresses);
        $selectedContactId=$contactId??($suggestedContactId?:($selectedLead?(int)($lead['customer_contact_id']??0):0));
        if(!in_array($selectedContactId,array_column($contactOptions,'id'),true)){$selectedContactId=0;}
        $contactMatchLabel=$contactId===null&&$suggestedContactId>0?'Ansprechpartner anhand der Mail vorgeschlagen. Bitte prüfen.':'';
        return compact('selectedCustomer','selectedTargetId','selectedLead','matchLabel','contactOptions','contactAddresses','selectedContactId','contactMatchLabel');
    }
}
