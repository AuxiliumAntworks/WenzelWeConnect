-- Optional shared catalog block. No existing offers, template selections or PDFs are changed.
-- Re-running preserves administrator changes and existing sector assignments.
START TRANSACTION;
INSERT INTO offer_blocks
    (category_id, code, name, description, block_type, group_code, sector_code,
     structure_area_key, default_display_number, default_title, default_content,
     default_data_json, default_text_align, config_json, is_required, is_repeatable,
     sort_order, is_active, created_at, updated_at)
SELECT c.id, 'custom.acceptance_signature.annahme', 'Schriftliche Angebotsannahme',
       'Unterschriften von Kunde und Mandant mit jeweils Ort und Datum.',
       'content', 'terms', 'general', 'general', '', 'Schriftliche Angebotsannahme', '',
       JSON_OBJECT('text_align', 'left', 'post_content', '', 'loaded_from_block', true),
       'left', JSON_OBJECT('editor', 'acceptance_signature'), 0, 1, 710, 1, NOW(), NOW()
FROM offer_block_categories c
WHERE c.code='terms'
  AND NOT EXISTS (SELECT 1 FROM offer_blocks WHERE code='custom.acceptance_signature.annahme');

INSERT INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at)
SELECT b.id, b.sector_code, 10, NOW(), NOW()
FROM offer_blocks b
WHERE b.code='custom.acceptance_signature.annahme'
  AND b.sector_code IS NOT NULL AND b.sector_code<>''
  AND NOT EXISTS (SELECT 1 FROM offer_block_sector_map m WHERE m.block_id=b.id);
COMMIT;
