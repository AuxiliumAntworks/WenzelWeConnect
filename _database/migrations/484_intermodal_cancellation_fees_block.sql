-- Neuer Baustein „Stornogebühren Intermodal“ (Nutzerauftrag 05.11.2026).
-- Editortyp „Tabelle“: Einleittext mit Editor (Variablenauswahl), Tabelle mit „|“ als Spaltentrenner,
-- Ausleittext. Ausschließlich der Leistungsgruppe Intermodal zugeordnet. Die Standardvorbelegung
-- (Text und Tabelle) pflegt der Nutzer in den Bausteineinstellungen. Additiv und wiederholbar:
-- ein bereits vorhandener Baustein mit diesem Code bleibt unverändert.
SET @wc_intermodal_cancellation_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

INSERT INTO offer_blocks
    (category_id, code, name, description, block_type, group_code, structure_area_key, sector_code,
     default_display_number, default_title, default_content, default_text_align, default_data_json, config_json,
     is_required, is_repeatable, sort_order, is_active, service_group_kinds, service_group_terms, created_at, updated_at)
SELECT
    COALESCE((SELECT b.category_id FROM offer_blocks b WHERE b.code='intermodal.delivery' LIMIT 1),
             (SELECT MIN(c.id) FROM offer_block_categories c)),
    'intermodal.cancellation_fees',
    'Stornogebühren Intermodal',
    'Stornogebühren für Intermodal-Leistungen: Freitext mit Editor und Tabelle (Spalten mit „|“ trennen). Nur in der Leistungsgruppe Intermodal.',
    'surcharge', 'surcharges', 'charges_surcharge', 'rail',
    '', 'Stornogebühren Intermodal', '', 'left',
    '{"text_align":"left","page_break_mode":"auto","keep_together":true,"table_headers":["Spalte 1","Spalte 2"],"table_rows":[["",""]]}',
    '{"editor":"table"}',
    0, 1, 135, 1, '["intermodal"]', 0, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM offer_blocks WHERE code='intermodal.cancellation_fees');

SET SESSION lock_wait_timeout=@wc_intermodal_cancellation_lock_wait;
