<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class VatCheckSchemaService
{
    public static function ensure(PDO $pdo): void {
        try {
            if (!DatabaseSchema::tableExists($pdo, 'customer_vat_checks')) {
                $pdo->exec('CREATE TABLE customer_vat_checks (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    customer_id INT UNSIGNED NULL,
                    uid_input VARCHAR(64) NOT NULL,
                    uid_checked VARCHAR(64) NULL,
                    country_code CHAR(2) NULL,
                    vat_number VARCHAR(40) NULL,
                    is_valid TINYINT(1) NOT NULL DEFAULT 0,
                    check_ok TINYINT(1) NOT NULL DEFAULT 0,
                    message VARCHAR(255) NULL,
                    vies_name VARCHAR(255) NULL,
                    vies_address TEXT NULL,
                    request_date VARCHAR(32) NULL,
                    checked_by INT UNSIGNED NULL,
                    checked_at DATETIME NOT NULL,
                    name_match_score INT NULL,
                    address_match_score INT NULL,
                    name_match_status VARCHAR(24) NULL,
                    address_match_status VARCHAR(24) NULL,
                    comparison_status VARCHAR(24) NULL,
                    comparison_summary VARCHAR(500) NULL,
                    system_name VARCHAR(255) NULL,
                    system_address TEXT NULL,
                    raw_json MEDIUMTEXT NULL,
                    created_at DATETIME NOT NULL,
                    INDEX idx_customer_vat_checks_customer (customer_id),
                    INDEX idx_customer_vat_checks_checked_at (checked_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            }
            $cols = DatabaseSchema::columns($pdo, 'customer_vat_checks');
            $addColumn = static function(string $sql) use ($pdo): void { try { $pdo->exec($sql); } catch (Throwable $e) {} };
            if (!isset($cols['name_match_score'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN name_match_score INT NULL AFTER request_date'); }
            if (!isset($cols['address_match_score'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN address_match_score INT NULL AFTER name_match_score'); }
            if (!isset($cols['name_match_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN name_match_status VARCHAR(24) NULL AFTER address_match_score'); }
            if (!isset($cols['address_match_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN address_match_status VARCHAR(24) NULL AFTER name_match_status'); }
            if (!isset($cols['comparison_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN comparison_status VARCHAR(24) NULL AFTER address_match_status'); }
            if (!isset($cols['comparison_summary'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN comparison_summary VARCHAR(500) NULL AFTER comparison_status'); }
            if (!isset($cols['system_name'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN system_name VARCHAR(255) NULL AFTER comparison_summary'); }
            if (!isset($cols['system_address'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN system_address TEXT NULL AFTER system_name'); }
            if (!isset($cols['check_source'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN check_source VARCHAR(40) NULL AFTER raw_json'); }
            if (!isset($cols['source_import_id'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN source_import_id BIGINT UNSIGNED NULL AFTER check_source'); }
        } catch (Throwable $e) {
            error_log('customer_vat_checks schema ensure failed: '.$e->getMessage());
        }
    }
}
