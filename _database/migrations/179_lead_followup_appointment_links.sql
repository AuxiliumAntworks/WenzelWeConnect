-- Verknüpfung von Folgeterminen mit Ursprungslead und Verlaufseintrag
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
SET @sql := IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=@db AND TABLE_NAME='leads' AND CONSTRAINT_NAME='fk_leads_parent_lead')=0,
  'ALTER TABLE leads ADD CONSTRAINT fk_leads_parent_lead FOREIGN KEY (parent_lead_id) REFERENCES leads(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=@db AND TABLE_NAME='leads' AND CONSTRAINT_NAME='fk_leads_source_entry')=0,
  'ALTER TABLE leads ADD CONSTRAINT fk_leads_source_entry FOREIGN KEY (source_entry_id) REFERENCES lead_entries(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
