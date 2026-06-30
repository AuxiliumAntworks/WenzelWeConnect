-- v213 / Zonen- und PLZ-Einteilung pro Land
-- Fachlogik: Es gibt genau eine Zoneneinteilung pro Land. Tarifmatrizen eines Landes verwenden diese Länder-Zonen.

CREATE TABLE IF NOT EXISTS freight_country_zones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    zone_number INT UNSIGNED NOT NULL,
    zone_name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_country_zone_number (country_code, zone_number),
    INDEX idx_freight_country_zones_country (country_code),
    INDEX idx_freight_country_zones_sort (country_code, sort_order, zone_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_country_zone_plz_ranges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_zone_id INT UNSIGNED NOT NULL,
    country_code CHAR(2) NOT NULL,
    plz_from VARCHAR(20) NOT NULL,
    plz_to VARCHAR(20) NOT NULL,
    label VARCHAR(120) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_country_zone_plz_zone (country_zone_id),
    INDEX idx_country_zone_plz_country (country_code, plz_from, plz_to),
    UNIQUE KEY uniq_country_zone_plz (country_zone_id, country_code, plz_from, plz_to),
    CONSTRAINT fk_country_zone_plz_zone FOREIGN KEY (country_zone_id) REFERENCES freight_country_zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO freight_country_zones (country_code, zone_number, zone_name, description, sort_order, created_at, updated_at)
SELECT
    UPPER(s.country_code) AS country_code,
    z.zone_number,
    COALESCE(NULLIF(MIN(z.zone_name), ''), CONCAT('Zone ', z.zone_number)) AS zone_name,
    MIN(z.description) AS description,
    COALESCE(MIN(z.sort_order), z.zone_number * 10) AS sort_order,
    NOW(), NOW()
FROM freight_tariff_zones z
JOIN freight_tariff_sets s ON s.id = z.tariff_set_id
WHERE s.country_code IS NOT NULL AND s.country_code <> '' AND z.zone_number > 0
GROUP BY UPPER(s.country_code), z.zone_number
ON DUPLICATE KEY UPDATE
    zone_name=VALUES(zone_name),
    description=VALUES(description),
    sort_order=VALUES(sort_order),
    updated_at=NOW();

INSERT IGNORE INTO freight_country_zone_plz_ranges (country_zone_id, country_code, plz_from, plz_to, label, sort_order, created_at, updated_at)
SELECT
    cz.id,
    UPPER(COALESCE(r.country_code, s.country_code)) AS country_code,
    r.plz_from,
    r.plz_to,
    r.label,
    r.sort_order,
    NOW(), NOW()
FROM freight_tariff_zone_plz_ranges r
JOIN freight_tariff_zones z ON z.id = r.zone_id
JOIN freight_tariff_sets s ON s.id = z.tariff_set_id
JOIN freight_country_zones cz ON cz.country_code = UPPER(s.country_code) AND cz.zone_number = z.zone_number
WHERE r.plz_from IS NOT NULL AND r.plz_from <> '' AND r.plz_to IS NOT NULL AND r.plz_to <> '';
