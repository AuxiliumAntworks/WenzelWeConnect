-- A loading meter is a quantity unit, not a pallet with inferred dimensions.
-- Preserve existing codes and deliberately inactive catalog entries.
INSERT IGNORE INTO freight_pallet_types
    (code, name, short_label, length_cm, width_cm, description, category_codes_json, is_active, sort_order, created_at, updated_at)
SELECT 'LDM', 'Lademeter', 'ldm', NULL, NULL,
       'Lademeter; die Anzahl entspricht dem Platzbedarf in ldm, auch mit Dezimalstellen.',
       '["general_cargo","ftl_ltl","public_request"]', 1, 190, NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM freight_pallet_types
    WHERE UPPER(TRIM(code)) IN ('LDM', 'LADEMETER')
       OR LOWER(TRIM(name)) REGEXP '^(ldm[.]?|lademetern?)($|[[:space:](·])'
);
