<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadReadFilter,OfferReadFilter,TenantCustomerRelation,TenantScopeReadFilter};
use PDO;

/** Shared, permission-filtered projections for search, pins and the daily agenda. */
final class WorkspaceEntityService
{
    public const TYPES = ['lead'=>'Lead','contact'=>'Kontakt','offer'=>'Angebot','tender'=>'Ausschreibung','customer'=>'Kunde','price_request'=>'Preisanfrage','service_group'=>'Leistungsgruppe'];

    public function __construct(private PDO $pdo, private array $user, private ?int $tenant, private array $permissions) {}

    public function rows(string $type, string $query = '', ?int $id = null, bool $today = false, ?\DateTimeImmutable $now = null, bool $currentLeads = false): array
    {
        if ($currentLeads && ($type !== 'lead' || $today || $id !== null)) throw new \InvalidArgumentException('Ungültige Lead-Auswahl.');
        if (!isset(self::TYPES[$type])) throw new \InvalidArgumentException('Unbekannter Eintragstyp.');
        // Spot requests are still a legacy-only workflow. Resolve explicit pins only.
        if ($type === 'price_request' && ($this->tenant !== null || $id === null || $today)) return [];
        // Nutzerauftrag 10.11.2026: Leistungsgruppen werden nur als angeheftete Verweise aufgelöst (keine Suche/Tagesübersicht).
        if ($type === 'service_group' && ($id === null || $today || $query !== '')) return [];
        $permission = match ($type) { 'offer', 'price_request', 'service_group'=>'offers.view', 'tender'=>'tenders.view', default=>'customers.view' };
        if (empty($this->permissions[$permission])) return [];
        $actor = (int)($this->user['id'] ?? 0);
        if ($actor <= 0) return [];
        $params = []; $where = ['1=1']; $due = 'NULL';
        [$from,$alias,$title,$status,$extra,$fields] = match ($type) {
            'price_request'=>['spot_price_requests spr LEFT JOIN offers o ON o.id=spr.offer_id LEFT JOIN customers c ON c.id=COALESCE(spr.customer_id,o.customer_id)','spr','spr.title','spr.status_code',"''",['spr.title']],
            'lead'=>['leads l LEFT JOIN customers c ON c.id=l.customer_id','l','l.subject','l.status_code',"''",['l.subject','c.name','c.main_customer_number']],
            'service_group'=>['offer_block_instances sg JOIN offers o ON o.id=sg.offer_id JOIN customers c ON c.id=o.customer_id','sg',"COALESCE(NULLIF(sg.title,''),'Leistungsgruppe')",'o.status','o.offer_number',[]],
            'offer'=>['offers o JOIN customers c ON c.id=o.customer_id','o',"COALESCE(NULLIF(o.title,''),o.project_name,o.offer_number)",'o.status','o.offer_number',['o.offer_number','o.title','o.project_name','c.name','c.main_customer_number']],
            'tender'=>['tenders td JOIN customers c ON c.id=td.customer_id','td','td.title','td.status_code',"''",['td.title','c.name','c.main_customer_number']],
            'contact'=>['customer_contacts cc JOIN customers c ON c.id=cc.customer_id','cc',"TRIM(CONCAT_WS(' ',NULLIF(cc.first_name,''),NULLIF(cc.last_name,'')))",'cc.status',"COALESCE(NULLIF(cc.email,''),NULLIF(cc.phone,''),cc.mobile)",['cc.first_name','cc.last_name','cc.email','cc.phone','cc.mobile','c.name','c.main_customer_number']],
            'customer'=>['customers c','c','c.name',"''",'c.city',['c.name','c.main_customer_number','c.email','c.phone','c.city']],
        };
        if ($type === 'lead') $where[] = 'l.deleted_at IS NULL';
        if ($type === 'tender') $where[] = \App\Tenancy\TenantTenderTrash::activeSql($this->pdo, 'td');
        if ($type === 'offer' || $type === 'service_group') $where[] = 'o.hidden_at IS NULL';
        if ($type === 'service_group') $where[] = "sg.is_enabled=1 AND COALESCE(sg.service_group_kind,'')<>''";
        if ($type === 'contact') $where[] = "COALESCE(cc.status,'active')<>'archived'";
        if ($this->tenant !== null) {
            if ($type === 'lead') { $filter = LeadReadFilter::forUser($actor,$this->tenant); $where[]=$filter['where']; $params += $filter['params']; }
            elseif ($type === 'offer' || $type === 'service_group') { $filter=OfferReadFilter::forUser($actor,$this->tenant); $where=array_merge($where,$filter['where']); $params += $filter['params']; }
            else {
                if ($type==='tender') {
                    $filter=TenantScopeReadFilter::forUser($actor,$this->tenant,'tenders');
                    $where[]=$filter['where']; $params += $filter['params'];
                } else {
                    // Shared customer identities use the existing customers.view grant.
                    $where[]="EXISTS(SELECT 1 FROM users u JOIN app_tenants t ON t.id=:customer_tenant JOIN tenant_workspace_releases wr ON wr.tenant_id=t.id AND wr.is_ready=1 LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id WHERE u.id=:customer_actor AND ".\App\Tenancy\TenantAccess::ACTIVE_ACCESS_SQL.")";
                    $params += [':customer_actor'=>$actor,':customer_tenant'=>$this->tenant];
                }
                $params[':entity_tenant']=$this->tenant;
                if ($type==='tender') { $where[]='td.tenant_id=:entity_tenant'; $where[]=TenantCustomerRelation::belongsToRow('td'); }
                else $where[]="EXISTS(SELECT 1 FROM customer_tenant_relations cr WHERE cr.customer_id=c.id AND cr.tenant_id=:entity_tenant AND COALESCE(cr.status,'active')<>'archived')";
            }
        }
        if ($id !== null) { $where[]="$alias.id=:entity_id"; $params[':entity_id']=$id; }
        foreach (preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $index=>$term) {
            $parts=[];
            foreach ([...$fields,"CAST($alias.id AS CHAR)"] as $fieldIndex=>$field) {
                $key=':search_'.$index.'_'.$fieldIndex;
                $parts[]="$field LIKE $key ESCAPE '!'";
                $params[$key]='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            }
            $where[]='('.implode(' OR ',$parts).')';
        }
        if ($currentLeads) {
            $where[] = "l.completed_at IS NULL AND NOT EXISTS(SELECT 1 FROM lead_statuses ls WHERE ls.code=l.status_code AND ls.is_closed=1)";
        }
        if ($today) {
            $now ??= new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));
            if ($type==='lead') {
                $due='COALESCE(l.follow_up_at,l.start_at)';
                $where[]='l.responsible_user_id=:today_user'; $params[':today_user']=$actor;
                $where[]="l.completed_at IS NULL AND NOT EXISTS(SELECT 1 FROM lead_statuses ls WHERE ls.code=l.status_code AND ls.is_closed=1)";
            } elseif ($type==='tender') {
                $due='td.submission_deadline';
                $where[]='NOT EXISTS(SELECT 1 FROM tender_statuses ts WHERE ts.code=td.status_code AND ts.is_final=1)';
                $where[]='(td.owner_user_id=:today_user OR td.processor_contact_id=:today_processor OR td.sales_contact_id=:today_sales)';
                $params += [':today_user'=>$actor,':today_processor'=>(int)($this->user['wenzel_contact_id']??0),':today_sales'=>(int)($this->user['wenzel_contact_id']??0)];
            } elseif ($type==='offer' && $this->tenant===null) {
                $where[]='NOT EXISTS(SELECT 1 FROM offer_statuses os WHERE os.status_key=o.status AND os.is_final=1)';
                $contacts=OfferApprovalDataService::userContactIds($this->pdo,$this->user);
                if (!$contacts) return [];
                $keys=[];foreach($contacts as $i=>$contact){$key=':approver_'.$i;$keys[]=$key;$params[$key]=(int)$contact;}
                $where[]="o.approval_status='requested' AND EXISTS(SELECT 1 FROM offer_approvals oa WHERE oa.offer_id=o.id AND oa.status='pending' AND oa.approver_contact_id IN (".implode(',',$keys).'))';
            } else return [];
            if ($due !== 'NULL') { $where[]="$due < :day_end"; $params[':day_end']=$now->modify('tomorrow')->setTime(0,0)->format('Y-m-d H:i:s'); }
        }
        $sql="SELECT $alias.id,c.id customer_id,".($type==='service_group'?'o.id offer_id,':'')."$title title,$status status,$extra extra,c.name customer_name,c.main_customer_number,$due due_at FROM $from WHERE ".implode(' AND ',$where).' ORDER BY '.($currentLeads?'l.updated_at DESC,':($today?"$due ASC,":''))."$alias.id DESC LIMIT ".($currentLeads?'3':($id!==null?'1':($today?'21':'6')));
        $statement=$this->pdo->prepare($sql); $statement->execute($params);
        return array_map(fn(array $row):array=>$this->item($type,$row),$statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function item(string $type,array $row): array
    {
        $id=(int)$row['id']; $customer=(int)$row['customer_id'];
        $url=match($type){
            'price_request'=>'/system/offers/price-requests/show?id='.$id,
            'contact'=>'/system/customers/show?id='.$customer.'&tab=contacts#customer-contact-'.$id,
            'customer'=>'/system/customers/show?id='.$id,
            'service_group'=>'/system/offers/show?id='.(int)$row['offer_id'].'#moved-'.$id,
            default=>'/system/'.['lead'=>'leads','offer'=>'offers','tender'=>'tenders'][$type].'/show?id='.$id,
        };
        // Legacy tender detail is not tenant-aware yet; use its scoped customer summary.
        if($type==='tender' && $this->tenant!==null) $url='/system/customers/show?id='.$customer.'&tab=offers#customer-tab-offers';
        if($this->tenant!==null) { [$url,$hash]=array_pad(explode('#',$url,2),2,'');$url.='&tenant='.$this->tenant.($hash!==''?'#'.$hash:''); }
        return ['type'=>$type,'id'=>$id,'label'=>self::TYPES[$type],'title'=>trim((string)$row['title'])?:self::TYPES[$type].' #'.$id,
            'meta'=>implode(' · ',array_filter([(string)($row['main_customer_number']??''),(string)$row['customer_name'],(string)($row['extra']??'')])),
            'status'=>(string)$row['status'],'due_at'=>$row['due_at'],'url'=>$url];
    }
}
