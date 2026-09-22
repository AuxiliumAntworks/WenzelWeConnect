<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use InvalidArgumentException;

/** First tenant-scoped read path. Does not load legacy helpers with write side effects. */
final class TenantOfferReader
{
    public function __construct(private readonly PDO $pdo) {}
    /** Up to 50 results plus a continuation indicator, ordered by stable ID. */
    public function page(int $user,int $tenant,string $query='',int $after=0): array
    {
        if($after<0||mb_strlen($query)>200)throw new InvalidArgumentException('Ungültiger Suchbereich.');
        $params=$this->parameters($user,$tenant);
        $params['after']=$after;
        $params['query']='%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($query)).'%';
        $sql=$this->select()." WHERE o.tenant_id=:object_tenant AND o.hidden_at IS NULL AND o.id>:after
            AND CONCAT_WS(' ',o.offer_number,o.title,c.name) LIKE :query ESCAPE '!'
            ORDER BY o.id LIMIT 51";
        $stmt=$this->pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>50;if($more)array_pop($rows);
        return ['rows'=>$rows,'more'=>$more,'next'=>$more?(int)$rows[49]['id']:null];
    }
    /** Missing, hidden, unassigned and unauthorized objects deliberately look identical. */
    public function find(int $user,int $tenant,int $offer): ?array
    {
        if($offer<=0)return null;
        $params=$this->parameters($user,$tenant);$params['offer']=$offer;
        $stmt=$this->pdo->prepare($this->select().' WHERE o.tenant_id=:object_tenant AND o.id=:offer AND o.hidden_at IS NULL');
        $stmt->execute($params);return $stmt->fetch(PDO::FETCH_ASSOC)?:null;
    }
    private function select(): string
    {
        // Same permission snapshot as the data read; no check-then-unfiltered-load gap.
        return 'SELECT o.id,o.offer_number,o.title,o.status,c.name AS customer_name
            FROM offers o JOIN customers c ON c.id=o.customer_id JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=o.tenant_id
            JOIN (SELECT 1 AS permitted FROM ('.OfferActionPermissionResolver::DECISION_SQL.') permission_rows
                HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=2
                   AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1) permission ON permission.permitted=1 AND '.OfferObjectScope::SQL;
    }
    private function parameters(int $user,int $tenant): array
    {
        return ['user_id'=>$user,'tenant_id'=>$tenant,'object_tenant'=>$tenant,
            'role_action'=>'action.offers.view','user_action'=>'action.offers.view','scope_user'=>$user,'scope_level'=>2];
    }
}
