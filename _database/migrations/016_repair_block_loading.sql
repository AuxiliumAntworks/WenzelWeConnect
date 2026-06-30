-- Reparatur für Baustein-Laden/Bearbeiten
-- Diese Migration ist idempotent und kann gefahrlos nach 014 erneut laufen.

ALTER TABLE offer_blocks
    MODIFY block_type ENUM('cover','intro_text','freight_table','route','surcharge','contact','terms','note','qr_link','validity','custom') NOT NULL DEFAULT 'custom';

CREATE TABLE IF NOT EXISTS offer_block_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    default_number_prefix VARCHAR(20) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER block_type,
    ADD COLUMN IF NOT EXISTS default_display_number VARCHAR(40) NULL AFTER group_code;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER block_code,
    ADD COLUMN IF NOT EXISTS display_number VARCHAR(40) NULL AFTER group_code,
    ADD COLUMN IF NOT EXISTS document_sort_order INT UNSIGNED NOT NULL DEFAULT 100 AFTER display_number,
    ADD COLUMN IF NOT EXISTS edit_status ENUM('open','complete','skipped') NOT NULL DEFAULT 'open' AFTER is_enabled,
    ADD COLUMN IF NOT EXISTS required_hint TEXT NULL AFTER edit_status;

INSERT IGNORE INTO offer_block_groups (code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at) VALUES
('cover', 'Deckblatt', 'Seite 1: Kunde, Titel, Adresse, Kundenlogo', '1', 100, 1, NOW(), NOW()),
('intro', 'Einleitung', 'Seite 2: Einleitung und Unterschriften', '2', 200, 1, NOW(), NOW()),
('freight', 'Frachtkosten', 'Frachtkosten und Tarifmatrizen', '3', 300, 1, NOW(), NOW()),
('surcharges', 'Zuschläge', 'Maut, Treibstoff, SVS, Gefahrgut, Zusatzleistungen', '4', 400, 1, NOW(), NOW()),
('terms', 'Bedingungen & Hinweise', 'Gültigkeit, Hinweise, Offert- und Übernahmebedingungen', '5', 500, 1, NOW(), NOW());

UPDATE offer_blocks SET group_code='cover', default_display_number='1', sort_order=100 WHERE code='cover.customer';
UPDATE offer_blocks SET group_code='intro', default_display_number='2', sort_order=200 WHERE code='intro.signature';
UPDATE offer_blocks SET group_code='freight', default_display_number='3', sort_order=300 WHERE code IN ('freight.table','freight.tariff_matrix');
UPDATE offer_blocks SET group_code='terms', default_display_number='5', sort_order=500 WHERE code='terms.conditions';

UPDATE offer_block_instances obi
LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
SET
  obi.group_code = COALESCE(obi.group_code, ob.group_code),
  obi.display_number = COALESCE(obi.display_number, ob.default_display_number),
  obi.document_sort_order = CASE WHEN obi.document_sort_order IS NULL OR obi.document_sort_order=100 THEN COALESCE(ob.sort_order, obi.sort_order, 100) ELSE obi.document_sort_order END,
  obi.edit_status = COALESCE(obi.edit_status, 'open')
WHERE obi.block_id IS NOT NULL;
