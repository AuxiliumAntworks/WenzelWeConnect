INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.view', 'Angebote anzeigen', 'offers', NOW(), NOW()),
('offers.edit', 'Angebote bearbeiten', 'offers', NOW(), NOW()),
('offers.calculate', 'Kalkulationen bearbeiten', 'offers', NOW(), NOW()),
('offers.templates', 'Angebotsvorlagen verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.view','offers.edit','offers.calculate','offers.templates');

CREATE TABLE IF NOT EXISTS offer_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT NULL,
    setting_type ENUM('text','number','bool','json') NOT NULL DEFAULT 'text',
    label VARCHAR(150) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_number_prefix', 'ANG', 'text', 'Angebotsnummer Präfix', 'Präfix für neue Angebotsnummern', 1, NOW(), NOW()),
('offer_number_year', '1', 'bool', 'Jahr in Angebotsnummer', 'Jahr als Bestandteil der Angebotsnummer verwenden', 1, NOW(), NOW()),
('offer_number_next', '1', 'number', 'Nächste Angebotsnummer', 'Laufende Nummer für das nächste Angebot', 1, NOW(), NOW()),
('default_validity_days', '14', 'number', 'Standard-Gültigkeit', 'Standardgültigkeit neuer Angebote in Tagen', 1, NOW(), NOW()),
('default_currency', 'EUR', 'text', 'Standardwährung', 'Standardwährung für Angebote', 1, NOW(), NOW());

CREATE TABLE IF NOT EXISTS offer_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    template_type ENUM('standard','project','framework','service') NOT NULL DEFAULT 'standard',
    intro_text MEDIUMTEXT NULL,
    footer_text MEDIUMTEXT NULL,
    terms_text MEDIUMTEXT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_templates_active (is_active),
    INDEX idx_offer_templates_type (template_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_templates (id, name, description, template_type, intro_text, footer_text, terms_text, is_default, is_active, created_at, updated_at) VALUES
(1, 'Standardangebot', 'Standardvorlage für neue Angebote', 'standard', 'Vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:', 'Wir freuen uns auf Ihre Rückmeldung.', 'Preise exkl. USt. sofern nicht anders angegeben. Angebot freibleibend bis zur schriftlichen Annahme.', 1, 1, NOW(), NOW());

CREATE TABLE IF NOT EXISTS offers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_number VARCHAR(60) NOT NULL UNIQUE,
    customer_id INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NULL,
    title VARCHAR(220) NOT NULL,
    project_name VARCHAR(220) NULL,
    status ENUM('draft','calculation','review','sent','accepted','rejected','expired','cancelled','archived') NOT NULL DEFAULT 'draft',
    offer_date DATE NULL,
    valid_until DATE NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    gross_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    margin_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    internal_note TEXT NULL,
    customer_note TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    sent_at DATETIME NULL,
    accepted_at DATETIME NULL,
    rejected_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offers_customer (customer_id),
    INDEX idx_offers_status (status),
    INDEX idx_offers_offer_date (offer_date),
    CONSTRAINT fk_offers_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_sections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    title VARCHAR(220) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_sections_offer (offer_id),
    CONSTRAINT fk_offer_sections_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    section_id INT UNSIGNED NULL,
    item_type ENUM('position','text','subtotal','optional') NOT NULL DEFAULT 'position',
    title VARCHAR(240) NOT NULL,
    description MEDIUMTEXT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    unit VARCHAR(40) NULL,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    gross_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_optional TINYINT(1) NOT NULL DEFAULT 0,
    calculation_json JSON NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_items_offer (offer_id),
    INDEX idx_offer_items_section (section_id),
    CONSTRAINT fk_offer_items_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_items_section FOREIGN KEY (section_id) REFERENCES offer_sections(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    document_type ENUM('pdf','attachment','calculation','export') NOT NULL DEFAULT 'pdf',
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NULL,
    file_size BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_offer_documents_offer (offer_id),
    CONSTRAINT fk_offer_documents_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
