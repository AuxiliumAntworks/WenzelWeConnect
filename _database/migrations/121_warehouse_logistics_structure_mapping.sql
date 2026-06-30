-- v1060: Lagerlogistik als dynamischer Subbaustein des Logistik-Überbausteins

INSERT INTO offer_structure_rules
    (area_key, label, parent_key, sort_order, numbering_enabled, is_superblock, is_active, created_at, updated_at)
VALUES
    ('warehouse_logistics', 'Lagerlogistik', 'logistics_container', 145, 1, 0, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    parent_key = VALUES(parent_key),
    sort_order = VALUES(sort_order),
    numbering_enabled = 1,
    is_superblock = 0,
    is_active = 1,
    updated_at = NOW();

UPDATE offer_blocks
SET structure_area_key = 'warehouse_logistics'
WHERE code = 'warehouse.logistics';

-- Bestehende Lagerlogistik-Instanzen auf den neuen Strukturbereich umstellen.
UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id = obi.block_id
SET obi.structure_area = 'warehouse_logistics',
    obi.updated_at = NOW()
WHERE ob.code = 'warehouse.logistics';
