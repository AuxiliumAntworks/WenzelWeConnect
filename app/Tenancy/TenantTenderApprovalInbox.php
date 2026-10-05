<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Open decisions assigned to the current user, with current rights in each query. */
final class TenantTenderApprovalInbox
{
    public function __construct(private PDO $pdo) {}
    public function page(int $actor,int $tenant,string $query='',int $page=1): array
    {
        if(!(new TenantTenderWorkspace($this->pdo))->allowed($actor,$tenant))throw new \DomainException('Kein Leserecht für Ausschreibungen.');
        if(!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>120||$page<1||$page>100000)throw new \InvalidArgumentException('Ungültiger Freigabefilter.');
        $conditions=[TenantTenderTrash::activeSql($this->pdo)];$params=[];
        foreach([['tenders','tender_',2],['tenders.documents','document_',2],['tenders.approval','approval_',3]] as [$scope,$prefix,$minimum]){
            $filter=TenantScopeReadFilter::forUser($actor,$tenant,$scope,$prefix,$minimum);$conditions[]=$filter['where'];$params+=$filter['params'];
        }
        $from=' FROM tenant_tender_approvals a JOIN tenders t ON t.id=a.tender_id AND t.tenant_id=a.tenant_id JOIN tenant_tender_approval_decisions d ON d.approval_id=a.id JOIN customers c ON c.id=t.customer_id';
        $where=" WHERE a.tenant_id=:tenant AND d.user_id=:recipient AND a.status='pending' AND d.status='pending' AND t.status_code='approval' AND NOT EXISTS(SELECT 1 FROM tenant_tender_approvals newer WHERE newer.tenant_id=a.tenant_id AND newer.tender_id=a.tender_id AND newer.id>a.id) AND ".implode(' AND ',$conditions)." AND CONCAT_WS(' ',t.title,c.name) LIKE :query ESCAPE '!'";
        $params+=[':tenant'=>$tenant,':recipient'=>$actor,':query'=>'%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%'];
        $s=$this->pdo->prepare('SELECT COUNT(*)'.$from.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT a.id,a.tender_id,a.mode,a.created_at,t.title,c.name AS customer_name,t.submission_deadline'.$from.$where.' ORDER BY t.submission_deadline IS NULL,t.submission_deadline,a.id LIMIT 25 OFFSET '.(($page-1)*25));$s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function attention(int $actor,int $tenant): array
    {
        if(!(new TenantTenderWorkspace($this->pdo))->allowed($actor,$tenant))return ['items'=>[],'more'=>false];
        $result=$this->page($actor,$tenant);$items=[];
        foreach(array_slice($result['rows'],0,20) as $row){
            $items[]=['type'=>'tender_approval','id'=>(int)$row['id'],'label'=>'Ausschreibungsfreigabe','title'=>$row['title'],
                'meta'=>$row['customer_name'].' · '.($row['mode']==='any'?'1 von X':'X von X'),'due_at'=>$row['submission_deadline'],
                'url'=>'/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$row['tender_id']])];
        }
        return ['items'=>$items,'more'=>$result['count']>20];
    }

}
