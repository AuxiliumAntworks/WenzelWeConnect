<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\TenantCustomerSearch;
use PDO;

/** Customer identities use the shared catalog with the converter's verified Wenzel scope. */
final class FreightConverterCustomers
{
    public function __construct(private readonly PDO $pdo) {}

    public function search(int $actor,array &$session,string $query): array
    {
        $scope=(new FreightConverterAccess($this->pdo))->context($actor,$session);
        $query=trim($query);
        if(mb_strlen($query)>200)throw new \InvalidArgumentException('Bitte höchstens 200 Zeichen suchen.');
        if(mb_strlen($query)<2)return [];
        return array_map(self::summary(...),(new TenantCustomerSearch($this->pdo))->search($scope['tenant'],$query));
    }

    /** Caller supplies its verified scope; writes lock existence/status in the same transaction. */
    public function selected(int $tenant,int $id,bool $lock=false): ?array
    {
        if($id<=0)return null;
        if($lock) {
            if(!$this->pdo->inTransaction())throw new \LogicException('Customer validation requires a transaction.');
            $s=$this->pdo->prepare('SELECT c.id,cr.status FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=? WHERE c.id=? FOR UPDATE');
            $s->execute([$tenant,$id]);
            if(!$s->fetch(PDO::FETCH_ASSOC))return null;
        }
        $rows=(new TenantCustomerSearch($this->pdo))->search($tenant,'',$id,0,$lock);
        return isset($rows[0])?self::summary($rows[0]):null;
    }

    private static function summary(array $row): array
    {
        return array_intersect_key($row,array_flip(['id','name','number','place','subline']));
    }
}
