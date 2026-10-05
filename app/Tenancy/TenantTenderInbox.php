<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Personal internal requests only; never exposes delivery tokens or document metadata. */
final class TenantTenderInbox
{
    public function __construct(private PDO $pdo) {}
    public function page(int $actor,int $tenant,string $query='',string $state='open',int $page=1,bool $awaitingReply=false): array
    {
        if(!(new TenantTenderWorkspace($this->pdo))->allowed($actor,$tenant))throw new \DomainException('Kein Leserecht für Ausschreibungen.');
        if(!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>120||!in_array($state,['open','accepted','review','withdrawn'],true)||$page<1||$page>100000)throw new \InvalidArgumentException('Ungültiger Posteingangsfilter.');
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','inbox_');
        $from=' FROM tender_price_requests r JOIN tenders t ON t.id=r.tender_id JOIN tenant_tender_request_writes w ON w.request_id=r.id AND w.tender_id=t.id AND w.tenant_id=t.tenant_id JOIN customers c ON c.id=t.customer_id';
        $where=" WHERE ".TenantTenderTrash::activeSql($this->pdo)." AND t.tenant_id=:tenant AND ".($state==='review'?'w.actor_id':'r.assigned_user_id')."=:recipient AND r.status_code=:state AND ".$scope['where']." AND CONCAT_WS(' ',r.reference_text,t.title,c.name) LIKE :q ESCAPE '!'";
        if($state==='review'&&$awaitingReply)throw new \InvalidArgumentException('Ungültiger Posteingangsfilter.');
        if($state==='review')$where.=" AND EXISTS(SELECT 1 FROM tender_price_request_messages m WHERE m.request_id=r.id AND m.sender_user_id=r.assigned_user_id)";
        if($awaitingReply)$where.=" AND NOT EXISTS(SELECT 1 FROM tender_price_request_messages m WHERE m.request_id=r.id AND m.sender_user_id=r.assigned_user_id)";
        $params=$scope['params']+[':tenant'=>$tenant,':recipient'=>$actor,':state'=>in_array($state,['accepted','withdrawn'],true)?$state:'internal_open',':q'=>'%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%'];
        $s=$this->pdo->prepare('SELECT COUNT(*)'.$from.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT r.id,r.tender_id,r.reference_text,r.internal_due_at,t.title AS tender_title,c.name AS customer_name'.$from.$where.' ORDER BY r.internal_due_at IS NULL,r.internal_due_at,r.id LIMIT 25 OFFSET '.(($page-1)*25));$s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    /** Current work hints, derived from workflow state; reading creates no delivery/read receipts. */
    public function attention(int $actor,int $tenant): array
    {
        if(!(new TenantTenderWorkspace($this->pdo))->allowed($actor,$tenant))return ['items'=>[],'more'=>false];
        $items=[];$more=false;
        foreach(['reply','review'] as $kind){
            $result=$kind==='reply'?$this->page($actor,$tenant,awaitingReply:true):$this->page($actor,$tenant,state:'review');
            $more=$more||$result['count']>20;
            foreach(array_slice($result['rows'],0,20) as $row){
                $items[]=['type'=>'tender_request','attention'=>$kind,'id'=>(int)$row['id'],'label'=>'Preisabfrage','title'=>$row['reference_text'],
                    'meta'=>$row['tender_title'].' · '.$row['customer_name'],'due_at'=>$row['internal_due_at'],
                    'url'=>'/system/tenders/requests?'.http_build_query(['tenant'=>$tenant,'id'=>$row['tender_id'],'conversation'=>$row['id']])];
            }
        }
        return ['items'=>$items,'more'=>$more];
    }

}
