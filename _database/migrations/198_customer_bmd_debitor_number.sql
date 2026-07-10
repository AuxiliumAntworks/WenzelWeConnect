-- v1434: BMD-Debitorennummer als Finanzstammdatum am Kunden.

SET @wz_schema := DATABASE();

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND COLUMN_NAME='bmd_debitor_number'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD COLUMN `bmd_debitor_number` VARCHAR(80) NULL AFTER `zvr_number`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customers' AND INDEX_NAME='idx_customers_bmd_debitor_number'),
    'SELECT 1',
    'ALTER TABLE `customers` ADD INDEX `idx_customers_bmd_debitor_number` (`bmd_debitor_number`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
