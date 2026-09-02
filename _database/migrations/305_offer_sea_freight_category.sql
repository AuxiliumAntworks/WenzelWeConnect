-- v1445: Eigene Bausteinkategorie Seefracht auch auf Systemen nachziehen,
-- auf denen der Seefracht-Baustein bereits mit der allgemeinen Frachtkategorie angelegt wurde.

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

UPDATE offer_blocks
SET category_id=(SELECT id FROM offer_block_categories WHERE code='sea_freight' LIMIT 1),
    group_code='logistics_services',
    sector_code='sea',
    structure_area_key='sea',
    updated_at=NOW()
WHERE code='sea.freight';
