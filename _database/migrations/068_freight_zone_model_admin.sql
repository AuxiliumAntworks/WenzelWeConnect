-- v272: Verwaltungsstruktur für viele Zonenmodelle und Matrizen.
-- Zonenmodelle sind eigene landbezogene Stammdaten mit Standort-/Absenderlogik,
-- eigenen Zonen und PLZ-Zuordnungen. Lademittel bleiben eigene Stammdaten.

CREATE TABLE IF NOT EXISTS freight_zone_model_zones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zone_model_id INT UNSIGNED NOT NULL,
    zone_number INT UNSIGNED NOT NULL,
    zone_name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_fzmmz_model (zone_model_id, sort_order, zone_number),
    UNIQUE KEY uq_fzmmz_model_number (zone_model_id, zone_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_zone_model_plz_ranges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zone_id INT UNSIGNED NOT NULL,
    plz_from VARCHAR(20) NOT NULL,
    plz_to VARCHAR(20) NOT NULL,
    label VARCHAR(180) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_fzmmr_zone (zone_id, sort_order, plz_from, plz_to),
    UNIQUE KEY uq_fzmmr_zone_range (zone_id, plz_from, plz_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO freight_zone_model_zones (zone_model_id, zone_number, zone_name, description, sort_order, created_at, updated_at)
SELECT DISTINCT
    s.zone_model_id,
    z.zone_number,
    z.zone_name,
    z.description,
    z.sort_order,
    NOW(),
    NOW()
FROM freight_tariff_sets s
JOIN freight_tariff_zones z ON z.tariff_set_id = s.id
WHERE s.zone_model_id IS NOT NULL AND s.zone_model_id > 0;

INSERT IGNORE INTO freight_zone_model_plz_ranges (zone_id, plz_from, plz_to, label, sort_order, created_at, updated_at)
SELECT DISTINCT
    mz.id,
    r.plz_from,
    r.plz_to,
    r.label,
    r.sort_order,
    NOW(),
    NOW()
FROM freight_tariff_sets s
JOIN freight_tariff_zones z ON z.tariff_set_id = s.id
JOIN freight_zone_model_zones mz ON mz.zone_model_id = s.zone_model_id AND mz.zone_number = z.zone_number
JOIN freight_tariff_zone_plz_ranges r ON r.zone_id = z.id
WHERE s.zone_model_id IS NOT NULL AND s.zone_model_id > 0;
