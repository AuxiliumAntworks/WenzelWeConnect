-- Fix für v35: Baustein-Editor robust installieren

-- 1) block_type ENUM um surcharge erweitern
ALTER TABLE offer_blocks
    MODIFY block_type ENUM('cover','intro_text','freight_table','route','surcharge','contact','terms','note','qr_link','validity','custom') NOT NULL DEFAULT 'custom';

-- 2) Gruppen-Tabelle sicher anlegen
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

INSERT IGNORE INTO offer_block_groups (code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at) VALUES
('cover', 'Deckblatt', 'Seite 1: Kunde, Titel, Adresse, Kundenlogo', '1', 100, 1, NOW(), NOW()),
('intro', 'Einleitung', 'Seite 2: Einleitung und Unterschriften', '2', 200, 1, NOW(), NOW()),
('freight', 'Frachtkosten', 'Frachtkosten und Tarifmatrizen', '3', 300, 1, NOW(), NOW()),
('surcharges', 'Zuschläge', 'Maut, Treibstoff, SVS, Gefahrgut, Zusatzleistungen', '4', 400, 1, NOW(), NOW()),
('terms', 'Bedingungen & Hinweise', 'Gültigkeit, Hinweise, Offert- und Übernahmebedingungen', '5', 500, 1, NOW(), NOW());

-- 3) Spalten sicher ergänzen
ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER block_type,
    ADD COLUMN IF NOT EXISTS default_display_number VARCHAR(40) NULL AFTER group_code;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER block_code,
    ADD COLUMN IF NOT EXISTS display_number VARCHAR(40) NULL AFTER group_code,
    ADD COLUMN IF NOT EXISTS document_sort_order INT UNSIGNED NOT NULL DEFAULT 100 AFTER display_number,
    ADD COLUMN IF NOT EXISTS edit_status ENUM('open','complete','skipped') NOT NULL DEFAULT 'open' AFTER is_enabled,
    ADD COLUMN IF NOT EXISTS required_hint TEXT NULL AFTER edit_status;

-- 4) Pflicht-/Standardbausteine zuordnen
UPDATE offer_blocks SET group_code='cover', default_display_number='1' WHERE code='cover.customer';
UPDATE offer_blocks SET group_code='intro', default_display_number='2' WHERE code='intro.signature';
UPDATE offer_blocks SET group_code='freight', default_display_number='3' WHERE code IN ('freight.table','freight.tariff_matrix');
UPDATE offer_blocks SET group_code='terms', default_display_number='5' WHERE code='terms.conditions';

-- 5) Zuschlagsbausteine sicher neu/anlegen
INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.delivery_time', 'Lieferzeiten', 'Baustein für Lieferzeiten.', 'surcharge', 'surcharges', '4.1', 'Lieferzeiten', 'Lieferzeiten gemäß Vereinbarung.', JSON_OBJECT('editor','text'), 0, 1, 410, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.transit_time', 'Laufzeiten', 'Baustein für Laufzeiten.', 'surcharge', 'surcharges', '4.2', 'Laufzeiten', 'Laufzeiten gemäß Vereinbarung.', JSON_OBJECT('editor','text'), 0, 1, 420, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.additional_costs', 'Mehrkosten', 'Baustein für allgemeine Mehrkosten.', 'surcharge', 'surcharges', '4.3', 'Mehrkosten', NULL, JSON_OBJECT('editor','amount_text'), 0, 1, 430, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.toll', 'Mautzuschläge', 'Baustein für Mautzuschläge.', 'surcharge', 'surcharges', '4.4', 'Mautzuschläge', NULL, JSON_OBJECT('editor','percent_text'), 0, 1, 440, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.additional_services', 'Zusatzleistungen', 'Baustein für Zusatzleistungen.', 'surcharge', 'surcharges', '4.5', 'Zusatzleistungen', NULL, JSON_OBJECT('editor','text'), 0, 1, 450, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.swap_fees', 'Tauschgebühren', 'Baustein für Tauschgebühren.', 'surcharge', 'surcharges', '4.6', 'Tauschgebühren', NULL, JSON_OBJECT('editor','amount_text'), 0, 1, 460, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.length', 'Längenzuschläge', 'Baustein für Längenzuschläge.', 'surcharge', 'surcharges', '4.7', 'Längenzuschläge', NULL, JSON_OBJECT('editor','amount_text'), 0, 1, 470, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.hazardous_goods', 'Gefahrgutzuschläge', 'Baustein für Gefahrgutzuschläge.', 'surcharge', 'surcharges', '4.8', 'Gefahrgutzuschläge', NULL, JSON_OBJECT('editor','amount_text'), 0, 1, 480, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.svs', 'SVS-Versicherung', 'Baustein für SVS-Versicherung.', 'surcharge', 'surcharges', '4.9', 'SVS-Versicherung', NULL, JSON_OBJECT('editor','percent_text'), 0, 1, 490, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'surcharge.fuel', 'Treibstoffzuschläge', 'Baustein für Treibstoffzuschläge mit zentraler Tabelle und Benzinpreismonitor.', 'surcharge', 'surcharges', '4.10', 'Treibstoffzuschläge', NULL, JSON_OBJECT('editor','fuel_surcharge'), 0, 1, 500, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

-- 6) Bereits vorhandene Datensätze nachziehen
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.1', sort_order=410 WHERE code='surcharge.delivery_time';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.2', sort_order=420 WHERE code='surcharge.transit_time';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.3', sort_order=430 WHERE code='surcharge.additional_costs';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.4', sort_order=440 WHERE code='surcharge.toll';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.5', sort_order=450 WHERE code='surcharge.additional_services';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.6', sort_order=460 WHERE code='surcharge.swap_fees';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.7', sort_order=470 WHERE code='surcharge.length';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.8', sort_order=480 WHERE code='surcharge.hazardous_goods';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.9', sort_order=490 WHERE code='surcharge.svs';
UPDATE offer_blocks SET group_code='surcharges', default_display_number='4.10', sort_order=500 WHERE code='surcharge.fuel';

UPDATE offer_block_instances obi
LEFT JOIN offer_blocks ob ON ob.id = obi.block_id
SET
    obi.group_code = COALESCE(obi.group_code, ob.group_code),
    obi.display_number = COALESCE(obi.display_number, ob.default_display_number),
    obi.document_sort_order = CASE
        WHEN obi.document_sort_order IS NULL OR obi.document_sort_order = 100 THEN COALESCE(ob.sort_order, obi.sort_order, 100)
        ELSE obi.document_sort_order
    END
WHERE obi.group_code IS NULL OR obi.display_number IS NULL OR obi.document_sort_order IS NULL OR obi.document_sort_order = 100;
