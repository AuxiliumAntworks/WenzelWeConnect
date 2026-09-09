-- Independent address reconciliation. No revenue/profile tables are read or changed.
CREATE TABLE IF NOT EXISTS shippingnet_address_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    source_mtime BIGINT NOT NULL,
    status VARCHAR(30) NOT NULL,
    result_json LONGTEXT NOT NULL,
    archive_path VARCHAR(700) NULL,
    notification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    notification_error TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_sn_address_file (filename, sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raw source data and per-line state live in the run report, including unassigned addresses.
-- These flags on an assigned address belong exclusively to the company reconciliation.
SET @wz_schema := DATABASE();
SET @wz_sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_external_ids' AND COLUMN_NAME='is_customer_flag'), 'SELECT 1', 'ALTER TABLE customer_external_ids ADD COLUMN is_customer_flag TINYINT(1) NULL');
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
SET @wz_sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_external_ids' AND COLUMN_NAME='shippingnet_seen_at'), 'SELECT 1', 'ALTER TABLE customer_external_ids ADD COLUMN shippingnet_seen_at DATETIME NULL');
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
SET @wz_sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_external_ids' AND COLUMN_NAME='shippingnet_missing_since'), 'SELECT 1', 'ALTER TABLE customer_external_ids ADD COLUMN shippingnet_missing_since DATETIME NULL');
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
SET @wz_sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_external_ids' AND COLUMN_NAME='shippingnet_missing_ack_at'), 'SELECT 1', 'ALTER TABLE customer_external_ids ADD COLUMN shippingnet_missing_ack_at DATETIME NULL');
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
