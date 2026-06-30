-- v1063: Lagerlogistik verbindlich unter Logistik-Überbaustein einordnen

UPDATE offer_blocks
SET structure_area_key = 'warehouse_logistics',
    group_code = 'logistics_services',
    updated_at = NOW()
WHERE code = 'warehouse.logistics';

UPDATE offer_structure_rules
SET parent_key = 'logistics_container',
    sort_order = 145,
    numbering_enabled = 1,
    is_superblock = 0,
    is_active = 1,
    updated_at = NOW()
WHERE area_key = 'warehouse_logistics';

DELETE FROM offer_structure_rules
WHERE area_key = 'lagerlogistik';

-- Bestehende Lagerlogistik-Instanzen korrigieren, wenn pro Angebot genau
-- ein Logistik-Überbaustein vorhanden ist.
UPDATE offer_block_instances child
JOIN offer_blocks b ON b.id = child.block_id
JOIN (
    SELECT offer_id, MIN(id) AS parent_id
    FROM offer_block_instances
    WHERE structure_area = 'logistics_container'
      AND is_enabled = 1
    GROUP BY offer_id
    HAVING COUNT(*) = 1
) p ON p.offer_id = child.offer_id
SET child.structure_area = 'warehouse_logistics',
    child.structure_parent_id = p.parent_id,
    child.group_code = 'logistics_services',
    child.display_number = NULL,
    child.updated_at = NOW()
WHERE b.code = 'warehouse.logistics';
