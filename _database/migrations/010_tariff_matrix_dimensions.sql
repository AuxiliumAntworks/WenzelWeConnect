ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS pallet_type_code VARCHAR(80) NULL AFTER tariff_basis,
    ADD COLUMN IF NOT EXISTS pallet_type_name VARCHAR(180) NULL AFTER pallet_type_code,
    ADD COLUMN IF NOT EXISTS pallet_length_cm DECIMAL(8,2) NULL AFTER pallet_type_name,
    ADD COLUMN IF NOT EXISTS pallet_width_cm DECIMAL(8,2) NULL AFTER pallet_length_cm,
    ADD COLUMN IF NOT EXISTS max_weight_from_kg DECIMAL(10,2) NULL AFTER max_weight_kg,
    ADD COLUMN IF NOT EXISTS max_weight_to_kg DECIMAL(10,2) NULL AFTER max_weight_from_kg,
    ADD COLUMN IF NOT EXISTS matrix_key VARCHAR(220) NULL AFTER country_scope;

CREATE TABLE IF NOT EXISTS freight_pallet_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    length_cm DECIMAL(8,2) NULL,
    width_cm DECIMAL(8,2) NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_weight_classes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    weight_from_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    weight_to_kg DECIMAL(10,2) NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_countries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO freight_pallet_types (code, name, length_cm, width_cm, description, sort_order, created_at, updated_at) VALUES
('EUR_120x80', 'Europalette 120 × 80 cm', 120.00, 80.00, 'Standard-Europalette', 10, NOW(), NOW()),
('EW_100x70', 'Einwegpalette 100 × 70 cm', 100.00, 70.00, 'Einwegpalette laut Tarifdefinition', 20, NOW(), NOW()),
('EW_90x64', 'Einwegpalette 90 × 64 cm', 90.00, 64.00, 'Einwegpalette laut Tarifdefinition', 30, NOW(), NOW()),
('CUSTOM', 'Sonderformat', NULL, NULL, 'Individuelle Palettengröße', 999, NOW(), NOW());

INSERT IGNORE INTO freight_weight_classes (code, name, weight_from_kg, weight_to_kg, description, sort_order, created_at, updated_at) VALUES
('0_800', 'bis 800 kg', 0.00, 800.00, 'Standardgewichtsklasse laut aktueller Matrix', 10, NOW(), NOW()),
('CUSTOM', 'Sondergewicht', 0.00, NULL, 'Individuelle Gewichtsklasse', 999, NOW(), NOW());

INSERT IGNORE INTO freight_countries (country_code, name, description, sort_order, created_at, updated_at) VALUES
('AT', 'Österreich', 'Tarifland Österreich', 10, NOW(), NOW());

UPDATE freight_tariff_sets
SET
    pallet_type_code = COALESCE(pallet_type_code, 'EUR_120x80'),
    pallet_type_name = COALESCE(pallet_type_name, 'Europalette 120 × 80 cm / Einwegpaletten laut Tarif'),
    pallet_length_cm = COALESCE(pallet_length_cm, 120.00),
    pallet_width_cm = COALESCE(pallet_width_cm, 80.00),
    max_weight_from_kg = COALESCE(max_weight_from_kg, 0.00),
    max_weight_to_kg = COALESCE(max_weight_to_kg, max_weight_kg),
    matrix_key = COALESCE(matrix_key, CONCAT(country_code, '|EUR_120x80|0-', CAST(COALESCE(max_weight_kg, 800) AS CHAR)))
WHERE id = 1;

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('tariff_dimension_model', 'country_pallet_weight_zone_palletcount', 'text', 'Tarifmatrix-Dimensionen', 'Zielland + Palettengröße + Gewichtsklasse + Zone + Anzahl Paletten', 1, NOW(), NOW());
