<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
final class TenantCustomerRevenue
{
    public function __construct(private PDO $pdo){}
    public function page(int $actor,int $tenant,int $customer,mixed $requested=''):array
    {
        // Decision 19.11.2026: tenant revenue only with switch TENANT_REVENUE_READS and released area "revenue".
        if(!TenantRevenueAccess::releasedFor($this->pdo,$tenant))return ['ready'=>false,'years'=>[],'selection'=>'','count'=>0,'currencies'=>[],'sources'=>[]];
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'revenue');
        $s=$this->pdo->prepare('SELECT '.$permission['where']);$s->execute($permission['params']);
        if(!$s->fetchColumn())return ['ready'=>false,'years'=>[],'selection'=>'','count'=>0,'currencies'=>[],'sources'=>[]];
        $where="rf.tenant_id=:tenant AND rf.customer_id=:customer
          AND ".TenantCustomerRelation::belongsToRow('rf')."
          AND (rf.customer_address_id IS NULL OR EXISTS(SELECT 1 FROM customer_addresses ca WHERE ca.id=rf.customer_address_id AND ca.customer_id=rf.customer_id))
          AND (rf.customer_external_id IS NULL OR EXISTS(SELECT 1 FROM customer_external_ids cei WHERE cei.id=rf.customer_external_id AND cei.customer_id=rf.customer_id AND cei.source=rf.source))
          AND ".$permission['where'];
        $params=[':tenant'=>$tenant,':customer'=>$customer]+$permission['params'];
        $s=$this->pdo->prepare('SELECT DISTINCT YEAR(rf.period_month) AS year FROM revenue_facts rf WHERE '.$where.' AND YEAR(rf.period_month) BETWEEN 2000 AND 2100 ORDER BY year DESC');
        $s->execute($params);$years=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
        $current=(int)(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format('Y');
        $default=in_array($current,$years,true)?$current:($years[0]??$current);
        $selection=is_string($requested)&&($requested==='all'||(ctype_digit($requested)&&in_array((int)$requested,$years,true)))?($requested==='all'?'all':(string)(int)$requested):(string)$default;
        if($selection!=='all'){$where.=' AND rf.period_month>=:from_date AND rf.period_month<:to_date';$params[':from_date']=$selection.'-01-01';$params[':to_date']=((int)$selection+1).'-01-01';}
        $columns='rf.currency_code,COUNT(*) AS booking_count,COALESCE(SUM(rf.revenue),0) AS revenue,COALESCE(SUM(rf.costs),0) AS costs,COALESCE(SUM(rf.contribution_margin),0) AS contribution_margin';
        $s=$this->pdo->prepare('SELECT '.$columns.' FROM revenue_facts rf WHERE '.$where.' GROUP BY rf.currency_code ORDER BY rf.currency_code');$s->execute($params);$currencies=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare('SELECT rf.source,'.$columns.' FROM revenue_facts rf WHERE '.$where.' GROUP BY rf.source,rf.currency_code ORDER BY rf.source,rf.currency_code');$s->execute($params);$sources=$s->fetchAll(PDO::FETCH_ASSOC);
        return ['ready'=>true,'years'=>$years,'selection'=>$selection,'count'=>array_sum(array_column($currencies,'booking_count')),'currencies'=>$currencies,'sources'=>$sources];
    }
}
