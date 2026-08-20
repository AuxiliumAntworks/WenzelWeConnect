-- Leads können zusätzlich zu einem Angebot mit einer Ausschreibung verknüpft werden.

ALTER TABLE leads
    ADD COLUMN IF NOT EXISTS tender_id BIGINT UNSIGNED NULL AFTER offer_id,
    ADD INDEX IF NOT EXISTS idx_leads_tender (tender_id);

SET @db = DATABASE();
SET @fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=@db AND TABLE_NAME='leads' AND CONSTRAINT_NAME='fk_leads_tender'
);
SET @sql = IF(@fk_exists=0,
    'ALTER TABLE leads ADD CONSTRAINT fk_leads_tender FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
