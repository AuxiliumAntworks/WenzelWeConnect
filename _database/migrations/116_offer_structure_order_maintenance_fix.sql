-- v530: Wartbare Gruppenreihenfolge stabilisieren
-- Setzt den gewünschten Standard einmalig. Danach wird nicht mehr bei jedem Seitenaufruf überschrieben.

UPDATE offer_structure_rules SET sort_order = 0, parent_key = NULL, is_superblock = 0, numbering_enabled = 0, updated_at = NOW()
WHERE area_key = 'front';

UPDATE offer_structure_rules SET sort_order = 100, parent_key = NULL, is_superblock = 1, numbering_enabled = 1, updated_at = NOW()
WHERE area_key = 'logistics_container';

UPDATE offer_structure_rules SET sort_order = 110, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'road_destination';
UPDATE offer_structure_rules SET sort_order = 120, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'road_freight';
UPDATE offer_structure_rules SET sort_order = 130, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'road_transit';
UPDATE offer_structure_rules SET sort_order = 140, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'road_additional';
UPDATE offer_structure_rules SET sort_order = 150, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'rail';
UPDATE offer_structure_rules SET sort_order = 160, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'sea';
UPDATE offer_structure_rules SET sort_order = 170, parent_key = 'logistics_container', updated_at = NOW()
WHERE area_key = 'air';

UPDATE offer_structure_rules SET sort_order = 200, parent_key = NULL, is_superblock = 1, numbering_enabled = 1, updated_at = NOW()
WHERE area_key = 'charges_container';
UPDATE offer_structure_rules SET sort_order = 210, parent_key = 'charges_container', updated_at = NOW()
WHERE area_key = 'charges_extra';
UPDATE offer_structure_rules SET sort_order = 220, parent_key = 'charges_container', updated_at = NOW()
WHERE area_key = 'charges_surcharge';
UPDATE offer_structure_rules SET sort_order = 230, parent_key = 'charges_container', updated_at = NOW()
WHERE area_key = 'charges_insurance';

UPDATE offer_structure_rules SET sort_order = 700, parent_key = NULL, updated_at = NOW()
WHERE area_key = 'general';

UPDATE offer_structure_rules SET sort_order = 800, parent_key = NULL, updated_at = NOW()
WHERE area_key = 'terms';

UPDATE offer_structure_rules SET sort_order = 950, parent_key = NULL, is_superblock = 1, numbering_enabled = 1, updated_at = NOW()
WHERE area_key = 'contact_container';
UPDATE offer_structure_rules SET sort_order = 960, parent_key = 'contact_container', updated_at = NOW()
WHERE area_key = 'contact_company';
UPDATE offer_structure_rules SET sort_order = 970, parent_key = 'contact_container', updated_at = NOW()
WHERE area_key = 'contact_persons';
UPDATE offer_structure_rules SET sort_order = 980, parent_key = 'contact_container', updated_at = NOW()
WHERE area_key = 'contact_booking';
