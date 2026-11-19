<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class OfferSalesAssignmentService
{
    /**
     * Paket C-II-d, D8 (12.11.2026): with $tenant only offers of that tenant are considered (legacy path: legacy owner).
     * @return array{missing:int,assigned:int,without_default:int}
     */
    public function assignCustomerDefaultsToOffersWithoutSales(PDO $pdo, ?int $tenant = null): array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')
            || !\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')) {
            throw new RuntimeException('Die benötigten Angebots- und Unternehmensstammdaten sind noch nicht vollständig eingerichtet.');
        }

        $tenantFilter = $tenant !== null && \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id') ? ' AND o.tenant_id=:sales_defaults_tenant' : '';
        $stmt = $pdo->prepare('SELECT o.id AS offer_id,c.default_sales_contact_id
            FROM offers o
            JOIN customers c ON c.id=o.customer_id
            WHERE NOT EXISTS (
                SELECT 1
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id AND wc.is_active=1
                WHERE oca.offer_id=o.id AND oca.assignment_role="sales"
            )'.$tenantFilter.'
            ORDER BY o.id');
        $stmt->execute($tenantFilter !== '' ? [':sales_defaults_tenant'=>$tenant] : []);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = ['missing'=>count($rows), 'assigned'=>0, 'without_default'=>0];

        $insert = self::insertStatement($pdo);
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            foreach ($rows as $row) {
                $offerId = (int)($row['offer_id'] ?? 0);
                $salesId = (int)($row['default_sales_contact_id'] ?? 0);
                if ($offerId <= 0 || $salesId <= 0 || !\App\Services\OfferContactRoleService::isValid($pdo, $salesId, 'sales')) {
                    $result['without_default']++;
                    continue;
                }
                $insert->execute([':offer_id'=>$offerId, ':contact_id'=>$salesId]);
                if ($insert->rowCount() > 0) { $result['assigned']++; }
            }
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }

        return $result;
    }

    /** Shared INSERT of a default sales assignment (legacy path and tenant path, same columns and values). */
    public static function insertStatement(PDO $pdo): \PDOStatement
    {
        $columns = ['offer_id','contact_id','assignment_role'];
        $values = [':offer_id',':contact_id','"sales"'];
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order')) { $columns[]='sort_order'; $values[]='20'; }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer')) { $columns[]='show_on_offer'; $values[]='1'; }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')) { $columns[]='show_on_pdf'; $values[]='1'; }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'created_at')) { $columns[]='created_at'; $values[]='CURRENT_TIMESTAMP'; }
        return $pdo->prepare('INSERT INTO offer_contact_assignments ('.implode(',', $columns).') VALUES ('.implode(',', $values).')');
    }
}
