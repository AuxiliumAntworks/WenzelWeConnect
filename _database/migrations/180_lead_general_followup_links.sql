-- v1439: Allgemeine Parent-/Child-Verknüpfung für Folgeleads sicherstellen
SET @db := DATABASE();
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='leads' AND COLUMN_NAME='parent_lead_id')=0,
  'ALTER TABLE leads ADD COLUMN parent_lead_id BIGINT UNSIGNED NULL AFTER metadata_json', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='leads' AND COLUMN_NAME='source_entry_id')=0,
  'ALTER TABLE leads ADD COLUMN source_entry_id BIGINT UNSIGNED NULL AFTER parent_lead_id', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='leads' AND INDEX_NAME='idx_leads_parent')=0,
  'ALTER TABLE leads ADD INDEX idx_leads_parent (parent_lead_id,source_entry_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
