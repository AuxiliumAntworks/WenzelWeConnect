-- v311: Neuer Baustein "Frachtkosten Spot"
-- Angebotsbezogener, manueller Spot-Frachtkostenbaustein ohne Tarif-/Zonenmatrixbindung.

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER category_id,
    ADD COLUMN IF NOT EXISTS default_display_number VARCHAR(40) NULL AFTER default_title,
    ADD COLUMN IF NOT EXISTS default_data_json JSON NULL AFTER default_content,
    ADD COLUMN IF NOT EXISTS default_text_align VARCHAR(20) NULL AFTER default_data_json;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS group_code VARCHAR(80) NULL AFTER block_code,
    ADD COLUMN IF NOT EXISTS display_number VARCHAR(40) NULL AFTER group_code,
    ADD COLUMN IF NOT EXISTS document_sort_order INT UNSIGNED NOT NULL DEFAULT 100 AFTER display_number;

INSERT IGNORE INTO offer_block_categories (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES ('freight_spot', 'Frachtkosten Spot', 'Manuelle Spot-Frachtkosten mit variablen Zeilen.', 36, 1, NOW(), NOW());

INSERT IGNORE INTO offer_block_groups (code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at)
VALUES ('freight_spot', 'Frachtkosten Spot', 'Manuelle Spot-Frachtkosten ohne Tarif-/Zonenmatrix.', '3', 360, 1, NOW(), NOW());

UPDATE offer_block_groups
SET name='Frachtkosten Spot',
    description='Manuelle Spot-Frachtkosten ohne Tarif-/Zonenmatrix.',
    sort_order=360,
    is_active=1,
    updated_at=NOW()
WHERE code='freight_spot';

INSERT IGNORE INTO offer_blocks
(category_id, group_code, code, name, description, block_type, default_title, default_display_number, default_content, default_data_json, default_text_align, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id,
       'freight_spot',
       'freight.spot',
       'Frachtkosten Spot',
       'Manueller Spot-Frachtkostenbaustein mit Leistungszeitraum und variabler Zeilenmatrix.',
       'freight_table',
       'Frachtkosten Spot',
       '3',
       '',
       JSON_OBJECT(
           'editor','freight_spot',
           'spot_service_date_from','',
           'spot_service_date_to','',
           'spot_service_description','',
           'spot_rows', JSON_ARRAY(JSON_OBJECT('quantity','1','loading_unit_code','','loading_unit_label','','description','','price','')),
           'post_content','',
           'text_align','left'
       ),
       'left',
       JSON_OBJECT('editor','freight_spot','manual_offer_matrix',true),
       0,
       1,
       365,
       1,
       NOW(),
       NOW()
FROM offer_block_categories c
WHERE c.code='freight_spot';

UPDATE offer_blocks
SET category_id=(SELECT id FROM offer_block_categories WHERE code='freight_spot' LIMIT 1),
    group_code='freight_spot',
    name='Frachtkosten Spot',
    description='Manueller Spot-Frachtkostenbaustein mit Leistungszeitraum und variabler Zeilenmatrix.',
    block_type='freight_table',
    default_title='Frachtkosten Spot',
    config_json=JSON_OBJECT('editor','freight_spot','manual_offer_matrix',true),
    default_data_json=COALESCE(default_data_json, JSON_OBJECT(
           'editor','freight_spot',
           'spot_service_date_from','',
           'spot_service_date_to','',
           'spot_service_description','',
           'spot_rows', JSON_ARRAY(JSON_OBJECT('quantity','1','loading_unit_code','','loading_unit_label','','description','','price','')),
           'post_content','',
           'text_align','left'
    )),
    is_repeatable=1,
    is_active=1,
    sort_order=365,
    updated_at=NOW()
WHERE code='freight.spot';
