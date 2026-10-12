-- Catalog classification only. Never update existing offer instances or template contents.
-- Existing individual sector names/activation and unrelated service assignments survive.
START TRANSACTION;

INSERT IGNORE INTO offer_block_sectors
    (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES ('basis', 'Basis', 'Angebotsweite Bausteine wie Deckblatt, Einleitung und Kontakt', 5, 1, NOW(), NOW());

UPDATE offer_blocks SET sector_code='basis'
WHERE code IN ('cover.customer','intro.signature','wenzel.contact_group',
              'wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder')
  AND COALESCE(sector_code,'') IN ('','general');

INSERT IGNORE INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at)
SELECT id, 'basis', 5, NOW(), NOW() FROM offer_blocks
WHERE code IN ('cover.customer','intro.signature','wenzel.contact_group',
              'wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder')
  AND sector_code='basis';

DELETE mapping FROM offer_block_sector_map mapping
JOIN offer_blocks block ON block.id=mapping.block_id
WHERE block.code IN ('cover.customer','intro.signature','wenzel.contact_group',
                    'wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder')
  AND block.sector_code='basis' AND mapping.sector_code='general';

COMMIT;
