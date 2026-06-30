-- v151: Gemeinsame Datenbasis fuer Laufzeiten und Zusatzleistungen
-- Idempotent: kann gefahrlos mehrfach ausgefuehrt werden.

INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.services', 'Leistungen fuer Laufzeiten und Zusatzleistungen verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.services');

CREATE TABLE IF NOT EXISTS offer_service_options (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    price_mode ENUM('absolute','percent','on_request') NOT NULL DEFAULT 'absolute',
    price_value DECIMAL(12,4) NULL,
    linked_service_option_id INT UNSIGNED NULL,
    price_note VARCHAR(255) NULL,
    countries_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_service_options_active_sort (is_active, sort_order, title),
    INDEX idx_offer_service_options_linked_service (linked_service_option_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_service_options (title, description, price_mode, price_value, countries_json, is_active, sort_order, created_at, updated_at)
SELECT 'Standard Stückgut Österreich', 'Regellaufzeit gemäß Vereinbarung. Die konkrete Laufzeit ist abhängig von Abhol- und Zustellgebiet sowie Sendungsstruktur.', 'absolute', NULL, JSON_ARRAY('AT'), 1, 100, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_service_options);

UPDATE offer_blocks
SET config_json = JSON_OBJECT('editor', 'service_options'), updated_at = NOW()
WHERE code IN ('surcharge.transit_time', 'transit_time', 'surcharge.additional_services', 'additional_services');
