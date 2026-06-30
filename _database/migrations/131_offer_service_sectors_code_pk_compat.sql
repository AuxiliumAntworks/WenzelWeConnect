-- v1142: Kompatibilität für bestehende Sparten-Tabelle
-- Die Tabelle offer_block_sectors kann auf Bestandsdatenbanken code als PRIMARY KEY haben.
-- Die Anwendung nutzt Sparten deshalb ab sofort stabil über code und benötigt keine id-Spalte.

CREATE TABLE IF NOT EXISTS offer_block_sectors (
    code VARCHAR(80) NOT NULL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'general','Allgemein','Allgemeine Leistungen ohne spezifische Sparte',10,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='general');
INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'road','Straße','Straßen- und Stückgutlogistik',20,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='road');
INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'rail','Schiene','Schienenverkehr',30,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='rail');
INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'sea','Schiff / Seefracht','Schiff und Seefracht',40,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='sea');
INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'air','Luft','Luftfracht',50,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='air');
INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at)
SELECT 'warehouse','Lager','Lagerlogistik',60,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_sectors WHERE code='warehouse');

ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS sector_codes_json TEXT NULL AFTER countries_json;
