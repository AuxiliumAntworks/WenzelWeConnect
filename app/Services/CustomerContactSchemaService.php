<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerContactSchemaService
{
    public static function ensure(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'customer_contacts')) { return; }

        $columns = DatabaseSchema::columns($pdo, 'customer_contacts');
        $definitions = [
            'salutation' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'title' => 'VARCHAR(50) NULL',
            'first_name' => 'VARCHAR(100) NULL',
            'last_name' => 'VARCHAR(100) NULL',
            'position' => 'VARCHAR(150) NULL',
            'department' => 'VARCHAR(150) NULL',
            'email' => 'VARCHAR(255) NULL',
            'phone' => 'VARCHAR(80) NULL',
            'mobile' => 'VARCHAR(80) NULL',
            'birthday' => 'DATE NULL',
            'is_primary' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'is_offer_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'is_invoice_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'is_operations_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'note' => 'TEXT NULL',
            'cas_notes' => 'TEXT NULL',
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'active'",
            'created_by' => 'INT UNSIGNED NULL',
            'updated_by' => 'INT UNSIGNED NULL',
            'created_at' => 'DATETIME NULL',
            'updated_at' => 'DATETIME NULL',
        ];

        $alter = [];
        foreach ($definitions as $column => $definition) {
            if (!isset($columns[$column])) {
                $alter[] = 'ADD COLUMN `' . str_replace('`', '``', $column) . '` ' . $definition;
            }
        }
        if ($alter) {
            try {
                $pdo->exec('ALTER TABLE customer_contacts ' . implode(', ', $alter));
                DatabaseSchema::columns($pdo, 'customer_contacts', true);
            } catch (Throwable $e) {
                error_log('Customer contacts schema ensure failed: ' . $e->getMessage());
            }
        }

        try {
            $idx = $pdo->query("SHOW INDEX FROM customer_contacts WHERE Key_name='idx_contact_customer'");
            if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customer_contacts ADD INDEX idx_contact_customer (customer_id)'); }
        } catch (Throwable) {}
        try {
            $idx = $pdo->query("SHOW INDEX FROM customer_contacts WHERE Key_name='idx_contact_email'");
            if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customer_contacts ADD INDEX idx_contact_email (email)'); }
        } catch (Throwable) {}
    }
}
