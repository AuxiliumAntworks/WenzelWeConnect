-- v1198: Lead löschen als Soft Delete
-- Gelöschte Leads bleiben mit Verlauf, Dokumenten und Outlook-Bezug nachvollziehbar,
-- werden aber aus aktiven Listen und Kalenderansichten ausgeblendet.

SET @db_name := DATABASE();

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='leads' AND COLUMN_NAME='deleted_at') = 0,
  'ALTER TABLE leads ADD COLUMN deleted_at DATETIME NULL AFTER updated_at',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='leads' AND COLUMN_NAME='deleted_by') = 0,
  'ALTER TABLE leads ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='leads' AND COLUMN_NAME='delete_reason') = 0,
  'ALTER TABLE leads ADD COLUMN delete_reason VARCHAR(255) NULL AFTER deleted_by',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='leads' AND INDEX_NAME='idx_leads_deleted_at') = 0,
  'ALTER TABLE leads ADD INDEX idx_leads_deleted_at (deleted_at)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
