-- Optionaler, allgemein einsetzbarer Textbaustein. Keine Bestandsinstanzen
-- oder Standardvorlagen ändern. Erneute Ausführung erhält Administratoränderungen.
INSERT INTO offer_blocks
    (category_id, code, name, description, block_type, group_code, sector_code,
     structure_area_key, default_display_number, default_title, default_content,
     default_data_json, default_text_align, config_json, is_required, is_repeatable,
     sort_order, is_active, created_at, updated_at)
SELECT c.id, 'custom.text.rahmenvereinbarungen', 'Rahmenvereinbarungen',
       'Ergänzende Vereinbarungen, die in keinem anderen Baustein erfasst wurden.',
       'content', 'terms', 'general', 'general', '', 'Rahmenvereinbarungen', '',
       JSON_OBJECT('editor', 'free_text', 'text_align', 'left', 'post_content', ''),
       'left', JSON_OBJECT('editor', 'free_text'), 0, 1, 700, 1, NOW(), NOW()
FROM offer_block_categories c
WHERE c.code='terms'
  AND NOT EXISTS (SELECT 1 FROM offer_blocks WHERE code='custom.text.rahmenvereinbarungen');

-- Die Mehrsparten-Zuordnung wird nur ergänzt, solange noch keine Zuordnung besteht.
INSERT INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at)
SELECT b.id, b.sector_code, 10, NOW(), NOW()
FROM offer_blocks b
WHERE b.code='custom.text.rahmenvereinbarungen'
  AND b.sector_code IS NOT NULL AND b.sector_code<>''
  AND NOT EXISTS (SELECT 1 FROM offer_block_sector_map m WHERE m.block_id=b.id);
