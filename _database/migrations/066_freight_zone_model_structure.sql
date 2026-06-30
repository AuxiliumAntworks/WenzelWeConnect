-- v270: Frachtkosten-Baustein fachlich neu strukturieren:
-- Land -> Zonenmodell -> Größe/Packmittel -> Gewicht -> Lademittel -> Zonenpreise
-- Das Zonenmodell enthält die Absender-/Standortlogik und die PLZ-Zuordnung.

CREATE TABLE IF NOT EXISTS freight_zone_models (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    name VARCHAR(180) NOT NULL,
    sender_location_label VARCHAR(180) NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_freight_zone_models_country (country_code, is_active),
    UNIQUE KEY uq_freight_zone_model_country_name (country_code, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS zone_model_id INT UNSIGNED NULL AFTER country_code,
    ADD COLUMN IF NOT EXISTS loading_equipment_code VARCHAR(80) NULL AFTER pallet_width_cm,
    ADD COLUMN IF NOT EXISTS loading_equipment_name VARCHAR(180) NULL AFTER loading_equipment_code;

CREATE INDEX IF NOT EXISTS idx_freight_tariff_sets_zone_model ON freight_tariff_sets (zone_model_id);

INSERT IGNORE INTO freight_zone_models (country_code, name, sender_location_label, description, is_active, sort_order, created_at, updated_at)
SELECT DISTINCT
    country_code,
    CASE
        WHEN NULLIF(TRIM(country_scope), '') IS NOT NULL THEN TRIM(country_scope)
        ELSE CONCAT('Standard ', country_code)
    END AS name,
    NULLIF(TRIM(country_scope), '') AS sender_location_label,
    'Aus bestehenden Tarifmatrizen automatisch übernommenes Zonenmodell.' AS description,
    1,
    100,
    NOW(),
    NOW()
FROM freight_tariff_sets
WHERE country_code IS NOT NULL AND country_code <> '';

UPDATE freight_tariff_sets s
JOIN freight_zone_models zm
  ON zm.country_code = s.country_code
 AND zm.name = CASE
        WHEN NULLIF(TRIM(s.country_scope), '') IS NOT NULL THEN TRIM(s.country_scope)
        ELSE CONCAT('Standard ', s.country_code)
    END
SET s.zone_model_id = zm.id
WHERE s.zone_model_id IS NULL;
