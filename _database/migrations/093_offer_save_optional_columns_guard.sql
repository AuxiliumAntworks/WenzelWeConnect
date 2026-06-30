-- v379: Kompatibilitaetsmigration fuer optionale Angebots- und Leistungsfelder
-- Ziel: Speichern darf nicht mit HTTP 500 abbrechen, wenn ein optionales Feld noch fehlt.

SET @db := DATABASE();

SET @sql := IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='sales_reminder_days') = 0,
  'ALTER TABLE offers ADD COLUMN sales_reminder_days int unsigned NOT NULL DEFAULT 0 AFTER valid_until',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='transit_time') = 0,
  'ALTER TABLE offer_service_options ADD COLUMN transit_time varchar(120) NULL AFTER description',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='scale_json') = 0,
  'ALTER TABLE offer_service_options ADD COLUMN scale_json json NULL AFTER price_note',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE offer_service_options
SET scale_json = JSON_ARRAY()
WHERE scale_json IS NULL;
