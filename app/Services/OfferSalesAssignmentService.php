<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class OfferSalesAssignmentService
{
    /** @return array{missing:int,assigned:int,without_default:int} */
    public function assignCustomerDefaultsToOffersWithoutSales(PDO $pdo): array
    {
        if (!\db_table_exists($pdo, 'offers')
            || !\db_table_exists($pdo, 'customers')
            || !\db_table_exists($pdo, 'wenzel_contacts')
            || !\db_table_exists($pdo, 'offer_contact_assignments')
            || !\db_column_exists('customers', 'default_sales_contact_id')) {
            throw new RuntimeException('Die benötigten Angebots- und Unternehmensstammdaten sind noch nicht vollständig eingerichtet.');
        }

        $stmt = $pdo->query('SELECT o.id AS offer_id,c.default_sales_contact_id
            FROM offers o
            JOIN customers c ON c.id=o.customer_id
            WHERE NOT EXISTS (
                SELECT 1
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id AND wc.is_active=1
                WHERE oca.offer_id=o.id AND oca.assignment_role="sales"
            )
            ORDER BY o.id');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = ['missing'=>count($rows), 'assigned'=>0, 'without_default'=>0];

        $columns = ['offer_id','contact_id','assignment_role'];
        $values = [':offer_id',':contact_id','"sales"'];
        if (\db_column_exists('offer_contact_assignments', 'sort_order')) { $columns[]='sort_order'; $values[]='20'; }
        if (\db_column_exists('offer_contact_assignments', 'show_on_offer')) { $columns[]='show_on_offer'; $values[]='1'; }
        if (\db_column_exists('offer_contact_assignments', 'show_on_pdf')) { $columns[]='show_on_pdf'; $values[]='1'; }
        if (\db_column_exists('offer_contact_assignments', 'created_at')) { $columns[]='created_at'; $values[]='CURRENT_TIMESTAMP'; }
        $insert = $pdo->prepare('INSERT INTO offer_contact_assignments ('.implode(',', $columns).') VALUES ('.implode(',', $values).')');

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
}
