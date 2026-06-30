-- v76: Frei anlegbare Baustein-Typen Freitext, Staffel und Tabelle
-- Die eigentliche Anlage erfolgt im Backend unter /admin/offers/blocks.
-- Diese Migration legt zusätzlich drei sofort nutzbare Vorlagen an.

INSERT IGNORE INTO offer_block_categories (code, name, description, sort_order, is_active, created_at, updated_at) VALUES
('custom', 'Individuelle Bausteine', 'Freitext-, Staffel- und Tabellenbausteine für individuelle Angebotsinhalte.', 80, 1, NOW(), NOW());

INSERT IGNORE INTO offer_blocks
(category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_by, updated_by, created_at, updated_at)
SELECT c.id, 'custom.text', 'Freitext', 'Individuell verwendbarer Freitext-Baustein.', 'custom', 'terms', '', 'Freitext', '',
JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'scale_rows',JSON_ARRAY(),'table_headers',JSON_ARRAY(),'table_rows',JSON_ARRAY(),'loaded_from_block',true),
JSON_OBJECT('editor','free_text'), 0, 1, 610, 1, NULL, NULL, NOW(), NOW()
FROM offer_block_categories c WHERE c.code='custom';

INSERT IGNORE INTO offer_blocks
(category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_by, updated_by, created_at, updated_at)
SELECT c.id, 'custom.scale', 'Staffel', 'Individuell verwendbarer Staffel-Baustein.', 'custom', 'surcharges', '', 'Staffel', '',
JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'scale_rows',JSON_ARRAY(JSON_ARRAY('Stufe 1','','')),'table_headers',JSON_ARRAY(),'table_rows',JSON_ARRAY(),'loaded_from_block',true),
JSON_OBJECT('editor','scale'), 0, 1, 620, 1, NULL, NULL, NOW(), NOW()
FROM offer_block_categories c WHERE c.code='custom';

INSERT IGNORE INTO offer_blocks
(category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_by, updated_by, created_at, updated_at)
SELECT c.id, 'custom.table', 'Tabelle', 'Individuell verwendbarer Tabellen-Baustein.', 'custom', 'terms', '', 'Tabelle', '',
JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'scale_rows',JSON_ARRAY(),'table_headers',JSON_ARRAY('Spalte 1','Spalte 2','Spalte 3'),'table_rows',JSON_ARRAY(JSON_ARRAY('','','')),'loaded_from_block',true),
JSON_OBJECT('editor','table'), 0, 1, 630, 1, NULL, NULL, NOW(), NOW()
FROM offer_block_categories c WHERE c.code='custom';
