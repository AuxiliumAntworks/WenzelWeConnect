-- v271: Frachtkosten-Hierarchie korrigieren.
-- Fachliche Struktur: Land -> Zonenmodell -> Lademittel inkl. Größe/Abmessung -> Gewicht -> Zonenpreise.
-- Die bestehenden pallet_type_* Spalten bleiben aus Kompatibilitätsgründen erhalten,
-- werden aber fachlich als Lademittel geführt. loading_equipment_* wird gespiegelt und nicht mehr als eigene Ebene verwendet.

UPDATE freight_tariff_sets
SET
    loading_equipment_code = pallet_type_code,
    loading_equipment_name = pallet_type_name,
    matrix_key = CONCAT(
        COALESCE(NULLIF(TRIM(country_code), ''), 'AT'), '|',
        COALESCE(zone_model_id, 0), '|',
        COALESCE(NULLIF(TRIM(pallet_type_code), ''), 'LM'), '|',
        COALESCE(max_weight_from_kg, 0), '-', COALESCE(max_weight_to_kg, max_weight_kg, 'open')
    )
WHERE 1=1;
