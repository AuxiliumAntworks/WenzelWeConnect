-- v1410: Korrekturworkflow für abweichende VIES-Adressen aus dem monatlichen UID-Prüfbericht.
-- Die bisherige Hauptadresse kann wahlweise als Projektadresse oder Niederlassungsadresse gesichert werden.

SET @wz_schema := DATABASE();

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_correction_status'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_correction_status` VARCHAR(24) NULL AFTER `raw_json`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_correction_type'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_correction_type` VARCHAR(24) NULL AFTER `address_correction_status`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_correction_address_id'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_correction_address_id` INT UNSIGNED NULL AFTER `address_correction_type`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_corrected_at'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_corrected_at` DATETIME NULL AFTER `address_correction_address_id`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_corrected_by'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_corrected_by` INT UNSIGNED NULL AFTER `address_corrected_at`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_correction_snapshot'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_correction_snapshot` MEDIUMTEXT NULL AFTER `address_corrected_by`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND COLUMN_NAME='address_correction_error'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD COLUMN `address_correction_error` TEXT NULL AFTER `address_correction_snapshot`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='monthly_vat_check_rows' AND INDEX_NAME='idx_monthly_vat_rows_correction'),
    'SELECT 1',
    'ALTER TABLE `monthly_vat_check_rows` ADD INDEX `idx_monthly_vat_rows_correction` (`run_id`,`address_correction_status`,`address_correction_type`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
