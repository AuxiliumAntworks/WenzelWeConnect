-- v58: Safety migration for Frachtkosten matrix selection
-- Ensures all dimension columns used by /admin/offers/freight exist.

ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS pallet_type_code VARCHAR(80) NULL AFTER tariff_basis,
    ADD COLUMN IF NOT EXISTS pallet_type_name VARCHAR(180) NULL AFTER pallet_type_code,
    ADD COLUMN IF NOT EXISTS pallet_length_cm DECIMAL(8,2) NULL AFTER pallet_type_name,
    ADD COLUMN IF NOT EXISTS pallet_width_cm DECIMAL(8,2) NULL AFTER pallet_length_cm,
    ADD COLUMN IF NOT EXISTS max_weight_from_kg DECIMAL(10,2) NULL AFTER max_weight_kg,
    ADD COLUMN IF NOT EXISTS max_weight_to_kg DECIMAL(10,2) NULL AFTER max_weight_from_kg,
    ADD COLUMN IF NOT EXISTS matrix_key VARCHAR(220) NULL AFTER country_scope;

UPDATE freight_tariff_sets
SET
    pallet_type_code = COALESCE(NULLIF(pallet_type_code, ''), 'EUR_120x80'),
    pallet_type_name = COALESCE(NULLIF(pallet_type_name, ''), 'Europalette 120 × 80 cm'),
    pallet_length_cm = COALESCE(pallet_length_cm, 120.00),
    pallet_width_cm = COALESCE(pallet_width_cm, 80.00),
    max_weight_from_kg = COALESCE(max_weight_from_kg, 0.00),
    max_weight_to_kg = COALESCE(max_weight_to_kg, max_weight_kg, 800.00),
    matrix_key = COALESCE(NULLIF(matrix_key, ''), CONCAT(country_code, '|', COALESCE(NULLIF(pallet_type_code, ''), 'EUR_120x80'), '|', CAST(COALESCE(max_weight_from_kg, 0) AS CHAR), '-', CAST(COALESCE(max_weight_to_kg, max_weight_kg, 800) AS CHAR)))
WHERE pallet_type_code IS NULL
   OR pallet_type_code = ''
   OR pallet_type_name IS NULL
   OR pallet_type_name = ''
   OR max_weight_from_kg IS NULL
   OR max_weight_to_kg IS NULL
   OR matrix_key IS NULL
   OR matrix_key = '';
