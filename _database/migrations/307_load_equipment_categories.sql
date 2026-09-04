ALTER TABLE freight_pallet_types
    ADD COLUMN IF NOT EXISTS short_label VARCHAR(40) NULL AFTER name,
    ADD COLUMN IF NOT EXISTS category_codes_json LONGTEXT NULL AFTER description;

UPDATE freight_pallet_types
SET category_codes_json = CASE
    WHEN code = 'CUSTOM' THEN '["general_cargo","ftl_ltl","sea_freight","rail_intermodal","warehouse","public_request"]'
    ELSE '["general_cargo","ftl_ltl","public_request"]'
END
WHERE category_codes_json IS NULL OR category_codes_json = '';

INSERT IGNORE INTO freight_pallet_types
    (code, name, short_label, length_cm, width_cm, description, category_codes_json, is_active, sort_order, created_at, updated_at)
VALUES
    ('SEA_20_DC', '20 ft Dry Container', '20 ft DC', NULL, NULL, '20-Fuß-Standardcontainer', '["sea_freight"]', 1, 210, NOW(), NOW()),
    ('SEA_40_DC', '40 ft Dry Container', '40 ft DC', NULL, NULL, '40-Fuß-Standardcontainer', '["sea_freight"]', 1, 220, NOW(), NOW()),
    ('SEA_40_HC', '40 ft High Cube', '40 ft HC', NULL, NULL, '40-Fuß-High-Cube-Container', '["sea_freight"]', 1, 230, NOW(), NOW()),
    ('SEA_45_HC', '45 ft High Cube', '45 ft HC', NULL, NULL, '45-Fuß-High-Cube-Container', '["sea_freight"]', 1, 240, NOW(), NOW()),
    ('SEA_20_REEFER', '20 ft Reefer', '20 ft Reefer', NULL, NULL, '20-Fuß-Kühlcontainer', '["sea_freight"]', 1, 250, NOW(), NOW()),
    ('SEA_40_REEFER', '40 ft Reefer', '40 ft Reefer', NULL, NULL, '40-Fuß-Kühlcontainer', '["sea_freight"]', 1, 260, NOW(), NOW()),
    ('SEA_20_OPEN_TOP', '20 ft Open Top', '20 ft Open Top', NULL, NULL, '20-Fuß-Open-Top-Container', '["sea_freight"]', 1, 270, NOW(), NOW()),
    ('SEA_40_OPEN_TOP', '40 ft Open Top', '40 ft Open Top', NULL, NULL, '40-Fuß-Open-Top-Container', '["sea_freight"]', 1, 280, NOW(), NOW()),
    ('SEA_20_FLAT_RACK', '20 ft Flat Rack', '20 ft Flat Rack', NULL, NULL, '20-Fuß-Flat-Rack-Container', '["sea_freight"]', 1, 290, NOW(), NOW()),
    ('SEA_40_FLAT_RACK', '40 ft Flat Rack', '40 ft Flat Rack', NULL, NULL, '40-Fuß-Flat-Rack-Container', '["sea_freight"]', 1, 300, NOW(), NOW());
