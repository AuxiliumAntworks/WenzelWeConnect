ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS max_weight_from_kg DECIMAL(10,2) NULL AFTER max_weight_kg,
    ADD COLUMN IF NOT EXISTS max_weight_to_kg DECIMAL(10,2) NULL AFTER max_weight_from_kg;

UPDATE freight_tariff_sets
SET
    max_weight_from_kg = COALESCE(max_weight_from_kg, 0.00),
    max_weight_to_kg = COALESCE(max_weight_to_kg, max_weight_kg)
WHERE max_weight_from_kg IS NULL OR max_weight_to_kg IS NULL;
