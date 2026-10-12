<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Tenant predicates for operational lead lookups, applied before result limits. */
final class TenantLeadLookupScope
{
    public function __construct(private PDO $pdo) {}

    public static function customerPredicate(string $column): string
    {
        if (!in_array($column, ['cc.customer_id', 'customers.id'], true)) {
            throw new \InvalidArgumentException('Invalid customer lookup column');
        }
        return "EXISTS (SELECT 1 FROM customers shared_customer WHERE shared_customer.id=$column) AND NOT EXISTS (SELECT 1 FROM customer_tenant_relations lookup_relation WHERE lookup_relation.customer_id=$column AND lookup_relation.tenant_id=:lookup_tenant AND lookup_relation.status IN ('archived','blocked'))";
    }

    public function customerAllowed(int $tenant, int $customer): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM customers WHERE id=:id AND '.self::customerPredicate('customers.id'));
        $stmt->execute([':id'=>$customer, ':lookup_tenant'=>$tenant]);
        return (bool)$stmt->fetchColumn();
    }

    public function offers(int $actor, int $tenant, int $customer): array
    {
        $scope = OfferReadFilter::forUser($actor, $tenant);
        $stmt = $this->pdo->prepare('SELECT o.id,o.offer_number,o.title FROM offers o WHERE o.customer_id=:customer AND o.hidden_at IS NULL AND '.implode(' AND ', $scope['where']).' ORDER BY o.created_at DESC,o.id DESC LIMIT 100');
        $stmt->execute([':customer'=>$customer] + $scope['params']);
        return array_map(static function(array $row): array {
            $label = trim((string)$row['offer_number'].' · '.(string)$row['title'], ' ·');
            return ['id'=>(int)$row['id'], 'label'=>$label !== '' ? $label : 'Angebot ohne Angebotsnummer'];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
