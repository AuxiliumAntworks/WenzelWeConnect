<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerAccessSchemaService
{
    public static function ensure(PDO $pdo): void
    {
        static $ready;
        $ready ??= new \WeakMap();
        if (isset($ready[$pdo])) { return; }
        if (!DatabaseSchema::tableExists($pdo, 'customer_request_access_tokens')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS customer_request_access_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            token_cipher TEXT NOT NULL,
            token_prefix VARCHAR(20) NOT NULL,
            access_type VARCHAR(20) NOT NULL DEFAULT 'request',
            pickup_address_id INT UNSIGNED NULL,
            delivery_address_id INT UNSIGNED NULL,
            allowed_service_types LONGTEXT NULL,
            allowed_package_types LONGTEXT NULL,
            allow_dangerous_goods TINYINT(1) NOT NULL DEFAULT 1,
            default_stackable VARCHAR(20) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NULL,
            last_used_at DATETIME NULL,
            use_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_customer_request_access_customer_type (customer_id, access_type),
            UNIQUE KEY uq_customer_request_access_hash (token_hash),
            KEY idx_customer_request_access_active (is_active, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        $accessColumns = DatabaseSchema::columns($pdo, 'customer_request_access_tokens');
        if (!isset($accessColumns['access_type'])) {
            $pdo->exec("ALTER TABLE customer_request_access_tokens ADD COLUMN access_type VARCHAR(20) NOT NULL DEFAULT 'request' AFTER token_prefix");
        }
        if (!isset($accessColumns['pickup_address_id'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN pickup_address_id INT UNSIGNED NULL AFTER access_type');
        }
        if (!isset($accessColumns['delivery_address_id'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN delivery_address_id INT UNSIGNED NULL AFTER pickup_address_id');
        }
        if (!isset($accessColumns['allowed_service_types'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allowed_service_types LONGTEXT NULL AFTER delivery_address_id');
        }
        if (!isset($accessColumns['allowed_package_types'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allowed_package_types LONGTEXT NULL AFTER allowed_service_types');
        }
        if (!isset($accessColumns['allow_dangerous_goods'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allow_dangerous_goods TINYINT(1) NOT NULL DEFAULT 1 AFTER allowed_package_types');
        }
        if (!isset($accessColumns['default_stackable'])) {
            $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN default_stackable VARCHAR(20) NULL AFTER allow_dangerous_goods');
        }
        try { $pdo->exec('ALTER TABLE customer_request_access_tokens DROP INDEX uq_customer_request_access_customer'); } catch (Throwable) {}
        try { $pdo->exec('ALTER TABLE customer_request_access_tokens ADD UNIQUE KEY uq_customer_request_access_customer_type (customer_id,access_type)'); } catch (Throwable) {}
        if (DatabaseSchema::tableExists($pdo, 'public_lead_requests')) {
            $cols = DatabaseSchema::columns($pdo, 'public_lead_requests');
            if (!isset($cols['customer_id'])) {
                try { $pdo->exec('ALTER TABLE public_lead_requests ADD COLUMN customer_id INT UNSIGNED NULL AFTER lead_id, ADD INDEX idx_public_lead_requests_customer (customer_id)'); } catch (Throwable $e) { error_log('public request customer_id migration failed: '.$e->getMessage()); }
            }
            $cols = DatabaseSchema::columns($pdo, 'public_lead_requests');
            if (!isset($cols['customer_contact_id'])) {
                try { $pdo->exec('ALTER TABLE public_lead_requests ADD COLUMN customer_contact_id INT UNSIGNED NULL AFTER customer_id, ADD INDEX idx_public_lead_requests_contact (customer_contact_id)'); } catch (Throwable $e) { error_log('public request customer_contact_id migration failed: '.$e->getMessage()); }
            }
        }
        $ready[$pdo] = true;
    }
}
