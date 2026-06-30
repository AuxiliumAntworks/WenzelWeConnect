INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.tariffs', 'Frachttarife verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.tariffs');

CREATE TABLE IF NOT EXISTS freight_tariff_sets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    tariff_basis ENUM('PAL','LDM','KG','custom') NOT NULL DEFAULT 'PAL',
    country_code CHAR(2) NOT NULL DEFAULT 'AT',
    country_scope VARCHAR(120) NULL,
    max_weight_kg DECIMAL(10,2) NULL,
    valid_from DATE NULL,
    valid_to DATE NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_freight_tariff_sets_active (is_active),
    INDEX idx_freight_tariff_sets_default (is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_tariff_zones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tariff_set_id INT UNSIGNED NOT NULL,
    zone_number INT UNSIGNED NOT NULL,
    zone_name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tariff_zone (tariff_set_id, zone_number),
    INDEX idx_freight_tariff_zones_set (tariff_set_id),
    CONSTRAINT fk_freight_tariff_zones_set FOREIGN KEY (tariff_set_id) REFERENCES freight_tariff_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_tariff_zone_plz_ranges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zone_id INT UNSIGNED NOT NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'AT',
    plz_from VARCHAR(12) NOT NULL,
    plz_to VARCHAR(12) NOT NULL,
    label VARCHAR(120) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_zone_plz_zone (zone_id),
    INDEX idx_zone_plz_range (country_code, plz_from, plz_to),
    CONSTRAINT fk_zone_plz_zone FOREIGN KEY (zone_id) REFERENCES freight_tariff_zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_tariff_price_rows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tariff_set_id INT UNSIGNED NOT NULL,
    pallet_count INT UNSIGNED NOT NULL,
    row_label VARCHAR(120) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tariff_pallet_row (tariff_set_id, pallet_count),
    CONSTRAINT fk_freight_tariff_price_rows_set FOREIGN KEY (tariff_set_id) REFERENCES freight_tariff_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_tariff_prices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tariff_set_id INT UNSIGNED NOT NULL,
    price_row_id INT UNSIGNED NOT NULL,
    zone_id INT UNSIGNED NOT NULL,
    net_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tariff_price (price_row_id, zone_id),
    INDEX idx_tariff_prices_set (tariff_set_id),
    CONSTRAINT fk_tariff_prices_set FOREIGN KEY (tariff_set_id) REFERENCES freight_tariff_sets(id) ON DELETE CASCADE,
    CONSTRAINT fk_tariff_prices_row FOREIGN KEY (price_row_id) REFERENCES freight_tariff_price_rows(id) ON DELETE CASCADE,
    CONSTRAINT fk_tariff_prices_zone FOREIGN KEY (zone_id) REFERENCES freight_tariff_zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_freight_tariff_lines (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    block_instance_id INT UNSIGNED NULL,
    tariff_set_id INT UNSIGNED NULL,
    zone_id INT UNSIGNED NULL,
    price_row_id INT UNSIGNED NULL,
    pallet_count INT UNSIGNED NOT NULL DEFAULT 1,
    route_label VARCHAR(220) NULL,
    from_text VARCHAR(220) NULL,
    to_text VARCHAR(220) NULL,
    net_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    note TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_freight_tariff_lines_offer (offer_id),
    INDEX idx_offer_freight_tariff_lines_block (block_instance_id),
    CONSTRAINT fk_offer_freight_lines_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_freight_lines_block FOREIGN KEY (block_instance_id) REFERENCES offer_block_instances(id) ON DELETE SET NULL,
    CONSTRAINT fk_offer_freight_lines_set FOREIGN KEY (tariff_set_id) REFERENCES freight_tariff_sets(id) ON DELETE SET NULL,
    CONSTRAINT fk_offer_freight_lines_zone FOREIGN KEY (zone_id) REFERENCES freight_tariff_zones(id) ON DELETE SET NULL,
    CONSTRAINT fk_offer_freight_lines_row FOREIGN KEY (price_row_id) REFERENCES freight_tariff_price_rows(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO freight_tariff_sets (id, name, description, tariff_basis, country_code, country_scope, max_weight_kg, currency, is_default, is_active, created_at, updated_at) VALUES
(1, 'Tarif auf Basis PAL-Verrechnung - komplett Österreich', 'Europalette 120x80 cm, Einwegpalette 100x70 cm, Einwegpalette 90x64 cm, maximal 800 kg', 'PAL', 'AT', 'Österreich', 800.00, 'EUR', 1, 1, NOW(), NOW());

INSERT IGNORE INTO freight_tariff_zones (id, tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at) VALUES
(1, 1, 1, 'Zone 1', 'PLZ 80-85, 74-75', 10, NOW(), NOW()),
(2, 1, 2, 'Zone 2', 'PLZ 23-28, 70-73, 86-87, 90-94', 20, NOW(), NOW()),
(3, 1, 3, 'Zone 3', 'PLZ 10-15, 20-22, 30-37, 40, 43-46, 48-51, 53-57, 88-89, 95-98', 30, NOW(), NOW()),
(4, 1, 4, 'Zone 4', 'PLZ 38-39, 41-42, 47, 52, 60-64, 99', 40, NOW(), NOW()),
(5, 1, 5, 'Zone 5', 'PLZ 65-69', 50, NOW(), NOW());

INSERT IGNORE INTO freight_tariff_zone_plz_ranges (zone_id, country_code, plz_from, plz_to, label, sort_order, created_at, updated_at) VALUES
(1, 'AT', '80', '85', 'PLZ 80-85', 10, NOW(), NOW()),
(1, 'AT', '74', '75', 'PLZ 74-75', 20, NOW(), NOW()),
(2, 'AT', '23', '28', 'PLZ 23-28', 10, NOW(), NOW()),
(2, 'AT', '70', '73', 'PLZ 70-73', 20, NOW(), NOW()),
(2, 'AT', '86', '87', 'PLZ 86-87', 30, NOW(), NOW()),
(2, 'AT', '90', '94', 'PLZ 90-94', 40, NOW(), NOW()),
(3, 'AT', '10', '15', 'PLZ 10-15', 10, NOW(), NOW()),
(3, 'AT', '20', '22', 'PLZ 20-22', 20, NOW(), NOW()),
(3, 'AT', '30', '37', 'PLZ 30-37', 30, NOW(), NOW()),
(3, 'AT', '40', '40', 'PLZ 40', 40, NOW(), NOW()),
(3, 'AT', '43', '46', 'PLZ 43-46', 50, NOW(), NOW()),
(3, 'AT', '48', '51', 'PLZ 48-51', 60, NOW(), NOW()),
(3, 'AT', '53', '57', 'PLZ 53-57', 70, NOW(), NOW()),
(3, 'AT', '88', '89', 'PLZ 88-89', 80, NOW(), NOW()),
(3, 'AT', '95', '98', 'PLZ 95-98', 90, NOW(), NOW()),
(4, 'AT', '38', '39', 'PLZ 38-39', 10, NOW(), NOW()),
(4, 'AT', '41', '42', 'PLZ 41-42', 20, NOW(), NOW()),
(4, 'AT', '47', '47', 'PLZ 47', 30, NOW(), NOW()),
(4, 'AT', '52', '52', 'PLZ 52', 40, NOW(), NOW()),
(4, 'AT', '60', '64', 'PLZ 60-64', 50, NOW(), NOW()),
(4, 'AT', '99', '99', 'PLZ 99', 60, NOW(), NOW()),
(5, 'AT', '65', '69', 'PLZ 65-69', 10, NOW(), NOW());

INSERT IGNORE INTO freight_tariff_price_rows (id, tariff_set_id, pallet_count, row_label, sort_order, created_at, updated_at) VALUES
(1, 1, 1, '1 Palette', 10, NOW(), NOW()),
(2, 1, 2, '2 Paletten', 20, NOW(), NOW()),
(3, 1, 3, '3 Paletten', 30, NOW(), NOW()),
(4, 1, 4, '4 Paletten', 40, NOW(), NOW()),
(5, 1, 5, '5 Paletten', 50, NOW(), NOW());

INSERT IGNORE INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at) VALUES
(1, 1, 1, 43.90, 'EUR', NOW(), NOW()),
(1, 1, 2, 48.52, 'EUR', NOW(), NOW()),
(1, 1, 3, 58.45, 'EUR', NOW(), NOW()),
(1, 1, 4, 65.91, 'EUR', NOW(), NOW()),
(1, 1, 5, 77.26, 'EUR', NOW(), NOW()),
(1, 2, 1, 72.76, 'EUR', NOW(), NOW()),
(1, 2, 2, 80.44, 'EUR', NOW(), NOW()),
(1, 2, 3, 96.80, 'EUR', NOW(), NOW()),
(1, 2, 4, 105.50, 'EUR', NOW(), NOW()),
(1, 2, 5, 121.48, 'EUR', NOW(), NOW()),
(1, 3, 1, 99.12, 'EUR', NOW(), NOW()),
(1, 3, 2, 106.79, 'EUR', NOW(), NOW()),
(1, 3, 3, 133.24, 'EUR', NOW(), NOW()),
(1, 3, 4, 144.48, 'EUR', NOW(), NOW()),
(1, 3, 5, 169.12, 'EUR', NOW(), NOW()),
(1, 4, 1, 130.27, 'EUR', NOW(), NOW()),
(1, 4, 2, 141.32, 'EUR', NOW(), NOW()),
(1, 4, 3, 179.25, 'EUR', NOW(), NOW()),
(1, 4, 4, 195.35, 'EUR', NOW(), NOW()),
(1, 4, 5, 226.78, 'EUR', NOW(), NOW()),
(1, 5, 1, 161.43, 'EUR', NOW(), NOW()),
(1, 5, 2, 175.85, 'EUR', NOW(), NOW()),
(1, 5, 3, 225.25, 'EUR', NOW(), NOW()),
(1, 5, 4, 246.21, 'EUR', NOW(), NOW()),
(1, 5, 5, 284.43, 'EUR', NOW(), NOW());


INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'freight.tariff_matrix', 'Tarifmatrix Paletten × Zone', 'Wiederholbarer Baustein: Tarifmatrix je Zielland mit Anzahl Paletten und Zone.', 'freight_table', 'Tarifmatrix', NULL, JSON_OBJECT('repeatable',true,'country_specific',true,'matrix_type','pallet_zone'), 0, 1, 35, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='freight';
