<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerHierarchySchemaService
{
    public static function ensure(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'customers')) { return; }
        $columns = DatabaseSchema::columns($pdo, 'customers');
        if (!isset($columns['parent_customer_id'])) {
            try {
                $pdo->exec('ALTER TABLE customers ADD COLUMN parent_customer_id INT UNSIGNED NULL');
                $columns = DatabaseSchema::columns($pdo, 'customers', true);
            } catch (Throwable $e) {
                error_log('Customer company hierarchy schema failed: '.$e->getMessage());
            }
        }
        if (isset($columns['parent_customer_id'])) {
            try {
                $idx = $pdo->query("SHOW INDEX FROM customers WHERE Key_name='idx_customers_parent_customer'");
                if (!$idx || !$idx->fetch()) {
                    $pdo->exec('ALTER TABLE customers ADD INDEX idx_customers_parent_customer (parent_customer_id)');
                }
            } catch (Throwable $e) {
                error_log('Customer company hierarchy index failed: '.$e->getMessage());
            }
        }
    }
}
