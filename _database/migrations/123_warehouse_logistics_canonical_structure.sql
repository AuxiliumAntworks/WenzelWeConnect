-- v1062: Lagerlogistik auf einen einzigen kanonischen Strukturschlüssel vereinheitlichen.
-- Der veraltete Schlüssel "lagerlogistik" wird entfernt; verwendet wird nur "warehouse_logistics".

START TRANSACTION;

-- 1. Kanonische Strukturregel sicherstellen.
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

-- 2. Baustein-Stammdaten verbindlich auf den kanonischen Schlüssel setzen.
UPDATE offer_blocks
SET structure_area_key = 'warehouse_logistics',
    updated_at = NOW()
WHERE code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik')
   OR structure_area_key = 'lagerlogistik';

-- 3. Bestehende Instanzen vereinheitlichen.
UPDATE offer_block_instances obi
LEFT JOIN offer_blocks ob ON ob.id = obi.block_id
SET obi.structure_area = 'warehouse_logistics',
    obi.updated_at = NOW()
WHERE ob.code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik')
   OR obi.structure_area = 'lagerlogistik'
   OR obi.block_code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik');

-- 4. Bei genau einem Logistik-Überbaustein je Angebot Lagerlogistik automatisch zuordnen.
UPDATE offer_block_instances child
JOIN (
    SELECT offer_id, MIN(id) AS parent_id
    FROM offer_block_instances
    WHERE structure_area = 'logistics_container'
      AND is_enabled = 1
    GROUP BY offer_id
    HAVING COUNT(*) = 1
) p ON p.offer_id = child.offer_id
LEFT JOIN offer_blocks ob ON ob.id = child.block_id
SET child.structure_parent_id = p.parent_id,
    child.updated_at = NOW()
WHERE child.is_enabled = 1
  AND (
      child.structure_area = 'warehouse_logistics'
      OR child.block_code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik')
      OR ob.code IN ('warehouse.logistics', 'logistics.warehouse', 'lagerlogistik')
  );

-- 5. Veraltete doppelte Strukturregel endgültig entfernen.
DELETE FROM offer_structure_rules
WHERE area_key = 'lagerlogistik';

COMMIT;
