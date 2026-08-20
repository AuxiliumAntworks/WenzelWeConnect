CREATE TABLE IF NOT EXISTS offer_companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    number_prefix VARCHAR(20) NOT NULL,
    service_scope VARCHAR(30) NOT NULL DEFAULT 'all',
    letterhead_path VARCHAR(500) NULL,
    sender_name VARCHAR(190) NULL,
    sender_address VARCHAR(500) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_offer_companies_prefix (number_prefix),
    INDEX idx_offer_companies_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_companies (name,number_prefix,service_scope,is_default,is_active,sort_order,created_at,updated_at)
SELECT 'Wenzel Logistics GmbH', COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_prefix' LIMIT 1),''),'AN'), 'all', 1, 1, 10, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_companies);

ALTER TABLE offers ADD COLUMN offer_company_id INT UNSIGNED NULL AFTER offer_number;
ALTER TABLE offers ADD INDEX idx_offers_offer_company (offer_company_id);
UPDATE offers SET offer_company_id=(SELECT id FROM offer_companies ORDER BY is_default DESC,sort_order,id LIMIT 1) WHERE offer_company_id IS NULL;
