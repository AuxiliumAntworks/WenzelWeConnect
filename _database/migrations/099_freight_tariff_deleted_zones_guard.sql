CREATE TABLE IF NOT EXISTS freight_tariff_deleted_zones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tariff_set_id INT UNSIGNED NOT NULL,
    zone_number INT UNSIGNED NOT NULL,
    zone_model_id INT UNSIGNED NULL,
    country_code CHAR(2) NULL,
    deleted_by INT UNSIGNED NULL,
    deleted_at DATETIME NOT NULL,
    UNIQUE KEY uq_freight_deleted_zone (tariff_set_id, zone_number),
    INDEX idx_freight_deleted_zone_model (zone_model_id, zone_number),
    INDEX idx_freight_deleted_zone_country (country_code, zone_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
