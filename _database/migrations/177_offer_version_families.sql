-- v1417: Angebotsversionen als gemeinsame Nummernfamilie (AN26-00001, AN26-00001-V2, ...)
SET @db := DATABASE();

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='version_root_id'),
  'SELECT 1',
  'ALTER TABLE offers ADD COLUMN version_root_id BIGINT UNSIGNED NULL AFTER offer_number'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='version_number'),
  'SELECT 1',
  'ALTER TABLE offers ADD COLUMN version_number INT UNSIGNED NOT NULL DEFAULT 1 AFTER version_root_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='source_offer_id'),
  'SELECT 1',
  'ALTER TABLE offers ADD COLUMN source_offer_id BIGINT UNSIGNED NULL AFTER version_number'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND INDEX_NAME='idx_offers_version_family'),
  'SELECT 1',
  'CREATE INDEX idx_offers_version_family ON offers(version_root_id, version_number)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND INDEX_NAME='idx_offers_source_offer'),
  'SELECT 1',
  'CREATE INDEX idx_offers_source_offer ON offers(source_offer_id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
