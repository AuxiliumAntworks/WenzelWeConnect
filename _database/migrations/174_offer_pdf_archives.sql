-- v1399: Unveränderliche PDF-Archivstände bei Freigabe und Kundenversand.

SET @wz_schema := DATABASE();

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND COLUMN_NAME='archive_event'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD COLUMN `archive_event` VARCHAR(30) NULL AFTER `document_type`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND COLUMN_NAME='offer_status_snapshot'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD COLUMN `offer_status_snapshot` VARCHAR(40) NULL AFTER `archive_event`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND COLUMN_NAME='sha256'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD COLUMN `sha256` CHAR(64) NULL AFTER `file_size`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND COLUMN_NAME='archived_at'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD COLUMN `archived_at` DATETIME NULL AFTER `sha256`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND COLUMN_NAME='is_immutable'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD COLUMN `is_immutable` TINYINT(1) NOT NULL DEFAULT 0 AFTER `archived_at`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='offer_documents' AND INDEX_NAME='idx_offer_documents_archive'),
    'SELECT 1',
    'ALTER TABLE `offer_documents` ADD INDEX `idx_offer_documents_archive` (`offer_id`,`archive_event`,`archived_at`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;
