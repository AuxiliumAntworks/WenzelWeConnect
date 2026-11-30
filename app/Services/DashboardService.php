<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use PDO;
use Throwable;

final class DashboardService
{
    public function load(PDO $pdo,array $user): array
    {
        $stats=['my_offers'=>0,'my_customers'=>0,'open_offers'=>0,'sent_offers'=>0,'accepted_offers'=>0,'my_gross_total'=>0.0];$offers=[];$customers=[];$statusCounts=[];$scope=['mode'=>'none','label'=>'Benutzerbezug','where'=>['1=0'],'params'=>[]];
        $ready=\App\Core\DatabaseSchema::tableExists($pdo,'offers')&&\App\Core\DatabaseSchema::tableExists($pdo,'customers');
        if(!$ready)return compact('stats','offers','customers','statusCounts','scope','ready');
        $scope=\App\Services\DashboardOfferScopeService::scope((int)($user['id'] ?? 0), $pdo,$user,'o');$where='('.implode(' OR ',$scope['where']).')';$params=$scope['params'];
        // 28.11.2026 (GM-5, Nutzerentscheidung, alle Mandanten): nur Angebote des Arbeitsmandanten; ohne Arbeitsmandant wie bisher.
        if(($dashboardTenant=\App\Tenancy\TenantRequestContext::current())!==null&&\App\Core\DatabaseSchema::hasColumn($pdo,'offers','tenant_id')){$where.=' AND o.tenant_id=:dash_tenant';$params[':dash_tenant']=(int)$dashboardTenant['tenant'];}
        $scalar=function(string $sql,array $queryParams) use($pdo): int|float{try{$stmt=$pdo->prepare($sql);$stmt->execute($queryParams);return $stmt->fetchColumn()?:0;}catch(Throwable){return 0;}};
        $stats['my_offers']=(int)$scalar('SELECT COUNT(*) FROM offers o WHERE '.$where,$params);
        $stats['open_offers']=(int)$scalar("SELECT COUNT(*) FROM offers o WHERE $where AND o.status IN ('draft','prepared','calculation','review','approval_pending')",$params);
        $stats['sent_offers']=(int)$scalar("SELECT COUNT(*) FROM offers o WHERE $where AND o.status='sent'",$params);
        $stats['accepted_offers']=(int)$scalar("SELECT COUNT(*) FROM offers o WHERE $where AND o.status='accepted'",$params);
        $stats['my_gross_total']=(float)$scalar('SELECT COALESCE(SUM(o.gross_total),0) FROM offers o WHERE '.$where,$params);
        try{$stmt=$pdo->prepare('SELECT o.status,COUNT(*) cnt FROM offers o WHERE '.$where.' GROUP BY o.status');$stmt->execute($params);foreach($stmt->fetchAll() as $row)$statusCounts[(string)$row['status']]=(int)$row['cnt'];}catch(Throwable){}
        try{$stmt=$pdo->prepare('SELECT o.*,c.name customer_name,c.main_customer_number,c.city customer_city FROM offers o JOIN customers c ON c.id=o.customer_id WHERE '.$where.' ORDER BY COALESCE(o.updated_at,o.created_at) DESC LIMIT 10');$stmt->execute($params);$offers=$stmt->fetchAll();}catch(Throwable){}
        $customerWhere=[];$customerParams=$params;$uid=(int)($user['id']??(int)($user['id'] ?? 0)??0);
        if(($scope['mode']??'')!=='contact'){if(\App\Core\DatabaseSchema::hasColumn($pdo,'customers','responsible_user_id')){$customerWhere[]='c.responsible_user_id=:dash_customer_responsible_uid';$customerParams[':dash_customer_responsible_uid']=$uid;}if(\App\Core\DatabaseSchema::hasColumn($pdo,'customers','created_by')){$customerWhere[]='c.created_by=:dash_customer_created_uid';$customerParams[':dash_customer_created_uid']=$uid;}}
        if($scope['where'])$customerWhere[]='EXISTS (SELECT 1 FROM offers o2 WHERE o2.customer_id=c.id AND '.str_replace('o.','o2.',$where).')';if(!$customerWhere)$customerWhere[]='1=0';$customerFilter='('.implode(' OR ',$customerWhere).')';
        $stats['my_customers']=(int)$scalar('SELECT COUNT(DISTINCT c.id) FROM customers c WHERE '.$customerFilter,$customerParams);
        try{$stmt=$pdo->prepare('SELECT c.id,c.name,c.main_customer_number,c.city,c.email,c.phone,c.status,COUNT(DISTINCT o.id) offer_count,MAX(o.updated_at) last_offer_at FROM customers c LEFT JOIN offers o ON o.customer_id=c.id'.(isset($customerParams[':dash_tenant'])?' AND o.tenant_id=:dash_tenant':'').' WHERE '.$customerFilter.' GROUP BY c.id ORDER BY COALESCE(MAX(o.updated_at),c.updated_at,c.created_at) DESC LIMIT 10');$stmt->execute($customerParams);$customers=$stmt->fetchAll();}catch(Throwable){}
        return compact('stats','offers','customers','statusCounts','scope','ready');
    }
}
