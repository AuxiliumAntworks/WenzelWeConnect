-- SVS-Versicherung als Preisstaffel je Sendung

CREATE TABLE IF NOT EXISTS offer_svs_insurance_scale (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    goods_value_from DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    goods_value_to DECIMAL(12,2) NULL,
    price_per_shipment DECIMAL(12,2) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    label VARCHAR(180) NOT NULL,
    note TEXT NULL,
    requires_request TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_svs_insurance_scale
(id, goods_value_from, goods_value_to, price_per_shipment, currency, label, note, requires_request, sort_order, is_active, created_at, updated_at)
VALUES
(1, 0.00, 1000.00, 4.00, 'EUR', 'Warenwert bis € 1.000,--', 'pro Sendung € 4,00', 0, 10, 1, NOW(), NOW()),
(2, 1000.01, 3000.00, 19.00, 'EUR', 'Warenwert bis € 3.000,--', 'pro Sendung € 19,00', 0, 20, 1, NOW(), NOW()),
(3, 3000.01, NULL, NULL, 'EUR', 'Warenwert über € 3.000,--', 'Versicherung nur auf Anfrage möglich', 1, 30, 1, NOW(), NOW());

UPDATE offer_blocks
SET
    block_type='surcharge',
    group_code='surcharges',
    default_display_number='4.9',
    default_title='SVS-Versicherung',
    default_content='Bei einem Warenwert bis € 1.000,-- pro Sendung € 4,00.\nBei einem Warenwert bis € 3.000,-- pro Sendung € 19,00.\nBei einem Warenwert über € 3.000,-- ist eine Versicherung nur auf Anfrage möglich.',
    config_json=JSON_OBJECT('editor','svs_scale','scale_table','offer_svs_insurance_scale'),
    sort_order=490,
    is_active=1,
    updated_at=NOW()
WHERE code='surcharge.svs';

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('svs_insurance_mode', 'scale', 'text', 'SVS-Versicherung Modus', 'SVS-Versicherung wird als Warenwert-Preisstaffel je Sendung berechnet.', 1, NOW(), NOW());
