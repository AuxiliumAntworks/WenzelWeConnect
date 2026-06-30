-- v1141: Sparten-Migration idempotent ohne Duplicate-Warnings
-- Hintergrund: Auf Bestandsdatenbanken kann offer_block_sectors bereits existieren
-- und Standardcodes wie general/road/rail/sea/air/warehouse enthalten.

SET @offer_block_sectors_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'offer_block_sectors'
);

SET @create_offer_block_sectors_sql := IF(
    @offer_block_sectors_exists = 0,
    'CREATE TABLE offer_block_sectors (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(80) NOT NULL UNIQUE,
        name VARCHAR(160) NOT NULL,
        description TEXT NULL,
        sort_order INT NOT NULL DEFAULT 100,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NULL,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT 1'
);
PREPARE create_offer_block_sectors_stmt FROM @create_offer_block_sectors_sql;
EXECUTE create_offer_block_sectors_stmt;
DEALLOCATE PREPARE create_offer_block_sectors_stmt;

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'general','Allgemein','Allgemeine Leistungen ohne spezifische Sparte',10,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'general');

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'road','Straße','Straßen- und Stückgutlogistik',20,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'road');

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'rail','Schiene','Schienenverkehr',30,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'rail');

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'sea','Schiff / Seefracht','Schiff und Seefracht',40,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'sea');

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'air','Luft','Luftfracht',50,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'air');

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'warehouse','Lager','Lagerlogistik',60,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code = 'warehouse');

ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS sector_codes_json TEXT NULL AFTER countries_json;
