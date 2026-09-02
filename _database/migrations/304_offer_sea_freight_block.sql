-- v1444: Schneller, strukturierter Angebotsbaustein für Seefracht.
-- Fachwerte werden je Angebotsinstanz als JSON-Snapshot gespeichert.

INSERT IGNORE INTO offer_block_categories
    (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES
    ('sea_freight', 'Seefracht', 'Strukturierte Seefracht-Angebote mit Relationen, Containern und Zusatzkosten.', 38, 1, NOW(), NOW());

UPDATE offer_block_categories
SET name='Seefracht',
    description='Strukturierte Seefracht-Angebote mit Relationen, Containern und Zusatzkosten.',
    sort_order=38,
    is_active=1,
    updated_at=NOW()
WHERE code='sea_freight';

INSERT INTO offer_structure_rules
    (area_key, label, parent_key, sort_order, numbering_enabled, is_superblock, is_active, created_at, updated_at)
VALUES
    ('sea', 'Seefracht', 'logistics_container', 160, 1, 0, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label=VALUES(label),
    parent_key=VALUES(parent_key),
    sort_order=VALUES(sort_order),
    numbering_enabled=1,
    is_superblock=0,
    is_active=1,
    updated_at=NOW();

INSERT IGNORE INTO offer_blocks
    (category_id, group_code, sector_code, structure_area_key, code, name, description,
     block_type, default_title, default_display_number, default_content,
     default_data_json, default_text_align, config_json,
     is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT
    c.id,
    'logistics_services',
    'sea',
    'sea',
    'sea.freight',
    'Seefracht',
    'Schnelle Erfassung wiederholbarer Seefracht-Relationen mit Incoterms, Container, Pauschalpreis, Routing, Carrier und separaten Kosten.',
    'custom',
    'Seefracht',
    '',
    '',
    JSON_OBJECT(
        'editor', 'sea_freight',
        'sea_freight', JSON_OBJECT(
            'relations', JSON_ARRAY(),
            'valid_until', '',
            'validity_basis', 'shipment'
        ),
        'text_align', 'left',
        'post_content', ''
    ),
    'left',
    JSON_OBJECT('editor', 'sea_freight', 'quick_entry', true),
    0,
    1,
    160,
    1,
    NOW(),
    NOW()
FROM offer_block_categories c
WHERE c.code='sea_freight'
LIMIT 1;

UPDATE offer_blocks
SET category_id=(SELECT id FROM offer_block_categories WHERE code='sea_freight' LIMIT 1),
    group_code='logistics_services',
    sector_code='sea',
    structure_area_key='sea',
    name='Seefracht',
    description='Schnelle Erfassung wiederholbarer Seefracht-Relationen mit Incoterms, Container, Pauschalpreis, Routing, Carrier und separaten Kosten.',
    block_type='custom',
    default_title='Seefracht',
    config_json=JSON_OBJECT('editor', 'sea_freight', 'quick_entry', true),
    is_repeatable=1,
    sort_order=160,
    is_active=1,
    updated_at=NOW()
WHERE code='sea.freight';

INSERT IGNORE INTO offer_block_sector_map
    (block_id, sector_code, sort_order, created_at, updated_at)
SELECT id, 'sea', 10, NOW(), NOW()
FROM offer_blocks
WHERE code='sea.freight';
