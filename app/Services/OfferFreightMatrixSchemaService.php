<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Maintains the existing compatibility schema for offer-owned freight matrices. */
final class OfferFreightMatrixSchemaService
{
    private static ?\WeakMap $initialized = null;

    public static function ensure(PDO $pdo): void {
        self::$initialized ??= new \WeakMap();
        if (isset(self::$initialized[$pdo])) { return; }
        self::$initialized[$pdo] = true;
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT UNSIGNED NULL,
                offer_id INT UNSIGNED NOT NULL,
                block_instance_id INT NULL,
                source_tariff_set_id INT NULL,
                zone_model_id INT NULL,
                name VARCHAR(255) NOT NULL,
                origin_label VARCHAR(255) NULL,
                destination_label VARCHAR(255) NULL,
                freight_type VARCHAR(80) NULL,
                load_unit_code VARCHAR(80) NULL,
                load_unit_name VARCHAR(255) NULL,
                weight_from_kg DECIMAL(12,2) NULL,
                weight_to_kg DECIMAL(12,2) NULL,
                height_cm DECIMAL(12,2) NULL,
                stackable VARCHAR(20) NULL,
                price_basis VARCHAR(80) NULL,
                currency VARCHAR(10) NOT NULL DEFAULT "EUR",
                valid_from DATE NULL,
                valid_to DATE NULL,
                status VARCHAR(40) NOT NULL DEFAULT "offer_specific",
                is_customized TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT NULL,
                updated_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                KEY idx_offer_freight_matrices_offer (offer_id, block_instance_id),
                KEY idx_offer_freight_matrices_source (source_tariff_set_id),
                KEY idx_offer_freight_matrices_zone_model (zone_model_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_rows (
                id INT AUTO_INCREMENT PRIMARY KEY,
                offer_matrix_id INT NOT NULL,
                source_price_row_id INT NULL,
                row_label VARCHAR(255) NOT NULL,
                pallet_count INT NULL,
                quantity_from DECIMAL(12,2) NULL,
                quantity_to DECIMAL(12,2) NULL,
                sort_order INT NOT NULL DEFAULT 100,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                KEY idx_offer_freight_matrix_rows_matrix (offer_matrix_id),
                KEY idx_offer_freight_matrix_rows_source (source_price_row_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_cells (
                id INT AUTO_INCREMENT PRIMARY KEY,
                offer_matrix_id INT NOT NULL,
                offer_matrix_row_id INT NOT NULL,
                source_zone_id INT NULL,
                source_offer_line_id INT NULL,
                zone_no INT NOT NULL,
                zone_label VARCHAR(120) NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(10) NOT NULL DEFAULT "EUR",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                KEY idx_offer_freight_matrix_cells_matrix (offer_matrix_id),
                KEY idx_offer_freight_matrix_cells_row (offer_matrix_row_id),
                KEY idx_offer_freight_matrix_cells_zone (zone_no, source_zone_id),
                KEY idx_offer_freight_matrix_cells_line (source_offer_line_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_price_adjustments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                offer_matrix_id INT NULL,
                offer_id INT NOT NULL,
                block_instance_id INT NULL,
                tariff_set_id INT NULL,
                adjustment_type VARCHAR(40) NOT NULL DEFAULT "zone_percent",
                percent_value DECIMAL(10,4) NULL,
                amount_value DECIMAL(12,2) NULL,
                zone_ids TEXT NULL,
                zone_numbers TEXT NULL,
                note TEXT NULL,
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_offer_freight_adjustments_offer (offer_id, block_instance_id),
                KEY idx_offer_freight_adjustments_matrix (offer_matrix_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            try {
                if (!isset(\App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_freight_price_adjustments')['amount_value'])) {
                    $pdo->exec('ALTER TABLE offer_freight_price_adjustments ADD COLUMN amount_value DECIMAL(12,2) NULL AFTER percent_value');
                }
            } catch (Throwable $ignore) {}
        } catch (Throwable $e) {
            error_log('offer freight matrix table ensure failed: '.$e->getMessage());
        }
    }
}
