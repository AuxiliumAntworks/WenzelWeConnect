-- v1086: Pflichtfeld Ort für Leads vom Typ Termin
SET @has_location := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'leads'
      AND COLUMN_NAME = 'location'
);
SET @sql := IF(
    @has_location = 0,
    'ALTER TABLE leads ADD COLUMN location VARCHAR(255) NULL AFTER subject',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
