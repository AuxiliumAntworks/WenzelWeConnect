-- v1418: Ablehnungsgründe für Angebote
CREATE TABLE IF NOT EXISTS offer_rejection_reasons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  label VARCHAR(190) NOT NULL,
  sort_order INT NOT NULL DEFAULT 100,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_offer_rejection_reasons_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @db := DATABASE();
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='rejection_reason_id')=0,
 'ALTER TABLE offers ADD COLUMN rejection_reason_id INT UNSIGNED NULL AFTER status','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='rejection_reason_label')=0,
 'ALTER TABLE offers ADD COLUMN rejection_reason_label VARCHAR(190) NULL AFTER rejection_reason_id','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='rejection_note')=0,
 'ALTER TABLE offers ADD COLUMN rejection_note TEXT NULL AFTER rejection_reason_label','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='rejected_at')=0,
 'ALTER TABLE offers ADD COLUMN rejected_at DATETIME NULL AFTER rejection_note','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offers' AND COLUMN_NAME='rejected_by')=0,
 'ALTER TABLE offers ADD COLUMN rejected_by INT NULL AFTER rejected_at','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at)
SELECT 'Zu teuer',10,1,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM offer_rejection_reasons WHERE label='Zu teuer');
INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at)
SELECT 'Zu spät abgegeben',20,1,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM offer_rejection_reasons WHERE label='Zu spät abgegeben');
INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at)
SELECT 'Keine Rückmeldung des Kunden',30,1,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM offer_rejection_reasons WHERE label='Keine Rückmeldung des Kunden');
