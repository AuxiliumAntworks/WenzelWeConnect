<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerAddressSchemaService
{
    public static function ensure(PDO $pdo): void {
        if (DatabaseSchema::tableExists($pdo, 'customers') && !DatabaseSchema::hasColumn($pdo, 'customers', 'default_delivery_equipment')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN default_delivery_equipment VARCHAR(80) NULL');
        }
        if (DatabaseSchema::tableExists($pdo, 'customers') && !DatabaseSchema::hasColumn($pdo, 'customers', 'default_loading_time_from')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_time_from TIME NULL AFTER default_delivery_equipment');
        }
        if (DatabaseSchema::tableExists($pdo, 'customers') && !DatabaseSchema::hasColumn($pdo, 'customers', 'default_loading_time_to')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_time_to TIME NULL AFTER default_loading_time_from');
        }
        if (DatabaseSchema::tableExists($pdo, 'customers') && !DatabaseSchema::hasColumn($pdo, 'customers', 'default_loading_schedule_json')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_schedule_json JSON NULL AFTER default_loading_time_to');
        }
        if (DatabaseSchema::tableExists($pdo, 'customers') && !DatabaseSchema::hasColumn($pdo, 'customers', 'default_loading_note')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_note TEXT NULL');
        }
        if (DatabaseSchema::tableExists($pdo, 'customers')) { DatabaseSchema::columns($pdo, 'customers', true); }
        if (!DatabaseSchema::tableExists($pdo, 'customer_addresses')) { return; }
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'name_addition')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN name_addition VARCHAR(255) NULL AFTER name');
            }
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'default_delivery_equipment')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_delivery_equipment VARCHAR(80) NULL AFTER is_default');
            }
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'default_loading_time_from')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_time_from TIME NULL AFTER default_delivery_equipment');
            }
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'default_loading_time_to')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_time_to TIME NULL AFTER default_loading_time_from');
            }
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'default_loading_schedule_json')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_schedule_json JSON NULL AFTER default_loading_time_to');
            }
            if (!DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'default_loading_note')) {
                $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_note TEXT NULL');
            }
            $stmt = $pdo->query("SHOW COLUMNS FROM customer_addresses LIKE 'address_type'");
            $column = $stmt ? ($stmt->fetch() ?: []) : [];
            $type = strtolower((string)($column['Type'] ?? ''));
            if ($type !== '' && (!str_contains($type, "'branch'") || !str_contains($type, "'project'"))) {
                $pdo->exec("ALTER TABLE customer_addresses MODIFY address_type ENUM('main','project','billing','shipping','loading','delivery','warehouse','branch','other') NOT NULL DEFAULT 'main'");
            }
        } catch (Throwable $e) {
            error_log('Customer addresses schema ensure failed: '.$e->getMessage());
        }
        DatabaseSchema::columns($pdo, 'customer_addresses', true);
    }
}
