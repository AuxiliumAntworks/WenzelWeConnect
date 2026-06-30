CREATE TABLE IF NOT EXISTS offer_block_sectors (
    code VARCHAR(40) NOT NULL PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at) VALUES
('general', 'Allgemein', 'Allgemeine Bausteine, die für alle Sparten verwendet werden können.', 10, 1, NOW(), NOW()),
('road', 'Straße', 'Bausteine für Straßentransporte und Stückgut Straße.', 20, 1, NOW(), NOW()),
('rail', 'Schiene', 'Bausteine für Bahn- und Schienentransporte.', 30, 1, NOW(), NOW()),
('sea', 'Schiff', 'Bausteine für See- und Binnenschiffstransporte.', 40, 1, NOW(), NOW()),
('air', 'Flug', 'Bausteine für Luftfracht.', 50, 1, NOW(), NOW()),
('warehouse', 'Lager', 'Bausteine für Lager, Umschlag und Fulfillment.', 60, 1, NOW(), NOW());

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS sector_code VARCHAR(40) NULL AFTER group_code;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS sector_code VARCHAR(40) NULL AFTER group_code;

UPDATE offer_blocks SET sector_code='general' WHERE sector_code IS NULL OR sector_code='';
UPDATE offer_block_instances obi
LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
SET obi.sector_code=COALESCE(NULLIF(ob.sector_code,''), 'general')
WHERE obi.sector_code IS NULL OR obi.sector_code='';

CREATE INDEX IF NOT EXISTS idx_offer_blocks_sector ON offer_blocks (sector_code);
CREATE INDEX IF NOT EXISTS idx_offer_block_instances_sector ON offer_block_instances (sector_code);
