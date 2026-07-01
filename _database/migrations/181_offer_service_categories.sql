SET @db := DATABASE();

CREATE TABLE IF NOT EXISTS offer_service_categories (
    code VARCHAR(80) NOT NULL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_service_categories (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES
    ('piece_goods', 'Stückgut', 'Stückgut-Leistungen für Frachtkostentabellen', 10, 1, NOW(), NOW()),
    ('ltl', 'LTL', 'Less-than-truckload / Teilladung', 20, 1, NOW(), NOW()),
    ('ftl', 'FTL', 'Full-truckload / Komplettladung', 30, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_active = VALUES(is_active),
    updated_at = NOW();

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='category_code')=0,
  'ALTER TABLE offer_service_options ADD COLUMN category_code VARCHAR(80) NULL AFTER transit_time', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='category_codes_json')=0,
  'ALTER TABLE offer_service_options ADD COLUMN category_codes_json TEXT NULL AFTER category_code', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE offer_service_options
SET category_codes_json = JSON_ARRAY(category_code)
WHERE category_code IS NOT NULL
  AND category_code <> ''
  AND (category_codes_json IS NULL OR category_codes_json = '');
