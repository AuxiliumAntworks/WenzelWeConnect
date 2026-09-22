<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Internal query parts from scoped readers only; never accepts request SQL. */
final class TenantCustomerScopedList
{
    public static function page(PDO $pdo, string $from, string $columns, string $where, array $params, string $order, string $joins = ''): array
    {
        if (!in_array($from,['leads l','offers o','tenders td','customer_documents d','customer_address_maps d'],true)) throw new \InvalidArgumentException('Unsupported customer section');
        $s=$pdo->prepare('SELECT COUNT(*) FROM '.$from.' WHERE '.$where);$s->execute($params);
        $count=(int)$s->fetchColumn();
        $s=$pdo->prepare('SELECT '.$columns.' FROM '.$from.$joins.' WHERE '.$where.' ORDER BY '.$order.' LIMIT 100');$s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
}
