<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Read-only event projection. Never returns stored payloads, tokens or document metadata. */
final class TenantTenderRequestHistory
{
    public function __construct(private PDO $pdo) {}
    public function page(int $actor,int $tenant,int $tender,int $request,int $page=1): array
    {
        if($request<1||$page<1||$page>100000)throw new \InvalidArgumentException('Ungültiger Historienbezug.');
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','history_');
        $base=' FROM tender_price_requests r JOIN tenders t ON t.id=r.tender_id JOIN tenant_tender_request_writes w ON w.request_id=r.id AND w.tender_id=t.id AND w.tenant_id=t.tenant_id';
        $where=' WHERE r.id=:request AND t.id=:tender AND t.tenant_id=:tenant AND '.$scope['where'];
        $params=$scope['params']+[':request'=>$request,':tender'=>$tender,':tenant'=>$tenant];
        $s=$this->pdo->prepare('SELECT r.reference_text,t.title AS tender_title'.$base.$where);$s->execute($params);$subject=$s->fetch(PDO::FETCH_ASSOC);
        if(!$subject)throw new \DomainException('Preisabfrage nicht verfügbar.');
        $events="(SELECT 0 AS sequence_id,tenant_id,tender_id,request_id,actor_id,'create' AS operation,occurred_at FROM tenant_tender_request_writes UNION ALL SELECT id,tenant_id,tender_id,request_id,actor_id,operation,occurred_at FROM tenant_tender_request_changes)";
        $join=' JOIN '.$events.' event ON event.request_id=r.id AND event.tenant_id=t.tenant_id AND event.tender_id=t.id';
        $s=$this->pdo->prepare('SELECT COUNT(*)'.$base.$join.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT event.operation,event.occurred_at,u.name AS actor_name'.$base.$join.' LEFT JOIN users u ON u.id=event.actor_id'.$where.' ORDER BY event.occurred_at DESC,event.sequence_id DESC LIMIT 25 OFFSET '.(($page-1)*25));$s->execute($params);
        return ['subject'=>$subject,'count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
}
