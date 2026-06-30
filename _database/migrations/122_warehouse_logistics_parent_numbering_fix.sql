-- v1061: Lagerlogistik zuverlässig dem Logistik-Überbaustein zuordnen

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
SET structure_area_key = 'warehouse_logistics',
    updated_at = NOW()
WHERE code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik');

-- Bestehende Lagerlogistik-Instanzen erhalten die korrekte Strukturfläche.
UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id = obi.block_id
SET obi.structure_area = 'warehouse_logistics',
    obi.updated_at = NOW()
WHERE ob.code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik');

-- Ist in einem Angebot genau ein Logistik-Überbaustein vorhanden, kann die
-- Parent-Zuordnung eindeutig automatisch nachgezogen werden.
UPDATE offer_block_instances child
JOIN offer_blocks child_block ON child_block.id = child.block_id
JOIN (
    SELECT offer_id, MIN(id) AS parent_id
    FROM offer_block_instances
    WHERE structure_area = 'logistics_container'
       OR block_code IN ('logistics.services', 'logistics.bundle')
    GROUP BY offer_id
    HAVING COUNT(*) = 1
) parent_map ON parent_map.offer_id = child.offer_id
SET child.structure_parent_id = parent_map.parent_id,
    child.updated_at = NOW()
WHERE child_block.code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik')
  AND (child.structure_parent_id IS NULL OR child.structure_parent_id = 0);
