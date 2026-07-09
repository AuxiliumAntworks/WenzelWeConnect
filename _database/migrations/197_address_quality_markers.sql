-- v1432: Persistente Qualitaetsmarker fuer fehlerhafte oder zu pruefende Adressstammdaten.

SET @wz_schema := DATABASE();

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='address_quality_status'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `address_quality_status` VARCHAR(24) NULL AFTER `country_code`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='address_quality_reason'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `address_quality_reason` TEXT NULL AFTER `address_quality_status`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='address_quality_source'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `address_quality_source` VARCHAR(50) NULL AFTER `address_quality_reason`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='address_quality_checked_at'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `address_quality_checked_at` DATETIME NULL AFTER `address_quality_source`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='address_quality_checked_by'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `address_quality_checked_by` INT UNSIGNED NULL AFTER `address_quality_checked_at`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND INDEX_NAME='idx_customers_address_quality'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD INDEX `idx_customers_address_quality` (`address_quality_status`,`address_quality_source`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND COLUMN_NAME='address_quality_status'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD COLUMN `address_quality_status` VARCHAR(24) NULL AFTER `country_code`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND COLUMN_NAME='address_quality_reason'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD COLUMN `address_quality_reason` TEXT NULL AFTER `address_quality_status`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND COLUMN_NAME='address_quality_source'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD COLUMN `address_quality_source` VARCHAR(50) NULL AFTER `address_quality_reason`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND COLUMN_NAME='address_quality_checked_at'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD COLUMN `address_quality_checked_at` DATETIME NULL AFTER `address_quality_source`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND COLUMN_NAME='address_quality_checked_by'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD COLUMN `address_quality_checked_by` INT UNSIGNED NULL AFTER `address_quality_checked_at`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_addresses' AND INDEX_NAME='idx_customer_addresses_address_quality'),
    'SELECT 1',
    'ALTER TABLE `customer_addresses` ADD INDEX `idx_customer_addresses_address_quality` (`address_quality_status`,`address_quality_source`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
