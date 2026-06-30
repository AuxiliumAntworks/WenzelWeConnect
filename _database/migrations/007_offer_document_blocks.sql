INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.blocks', 'Angebotsbausteine verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.blocks');

CREATE TABLE IF NOT EXISTS offer_block_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_block_categories (code, name, description, sort_order, is_active, created_at, updated_at) VALUES
('cover', 'Deckblatt', 'Kunde, Titel, Adresse, Kundenlogo', 10, 1, NOW(), NOW()),
('intro', 'Einleitung', 'Einleitender Text, Bearbeiter, Außendienst, Unterschrift', 20, 1, NOW(), NOW()),
('freight', 'Frachtkosten', 'Frachtkosten in Tabellenform mit Relationen, Lade- und Abladestellen', 30, 1, NOW(), NOW()),
('terms', 'Bedingungen', 'Offert- und Übernahmebedingungen, Hinweise, Gültigkeit', 90, 1, NOW(), NOW());

CREATE TABLE IF NOT EXISTS offer_blocks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    code VARCHAR(100) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    block_type ENUM('cover','intro_text','freight_table','route','surcharge','contact','terms','note','qr_link','validity','custom') NOT NULL DEFAULT 'custom',
    default_title VARCHAR(220) NULL,
    default_content MEDIUMTEXT NULL,
    config_json JSON NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    is_repeatable TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_blocks_category (category_id),
    INDEX idx_offer_blocks_active (is_active),
    CONSTRAINT fk_offer_blocks_category FOREIGN KEY (category_id) REFERENCES offer_block_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'cover.customer', 'Deckblatt: Kundendaten', 'Kunde, Titel, Adresse und optionales Kundenlogo auf Seite 1.', 'cover', 'Deckblatt', NULL, JSON_OBJECT('page',1,'fields',JSON_ARRAY('customer','title','address','customer_logo')), 1, 0, 10, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='cover';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'intro.signature', 'Einleitung mit Unterschrift', 'Einleitungstext mit Unterschrift Bearbeiter und/oder Außendienst auf Seite 2.', 'intro_text', 'Einleitung', 'Vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:', JSON_OBJECT('page',2,'signature_options',JSON_ARRAY('bearbeiter','aussendienst')), 1, 0, 20, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='intro';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'freight.table', 'Frachtkosten-Tabelle', 'Tabellarische Darstellung der Frachtkosten ab Seite 3.', 'freight_table', 'Frachtkosten', NULL, JSON_OBJECT('page_from',3,'supports_multiple_locations',true), 1, 1, 30, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='freight';

INSERT IGNORE INTO offer_blocks (category_id, code, name, description, block_type, default_title, default_content, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT c.id, 'terms.conditions', 'Offert- und Übernahmebedingungen', 'Zentral verwaltete Bedingungen für Angebote.', 'terms', 'Offert- und Übernahmebedingungen', 'Die Offert- und Übernahmebedingungen werden zentral verwaltet und im Angebot ausgegeben.', JSON_OBJECT('central',true), 1, 0, 90, 1, NOW(), NOW() FROM offer_block_categories c WHERE c.code='terms';

CREATE TABLE IF NOT EXISTS offer_block_instances (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    block_id INT UNSIGNED NULL,
    block_code VARCHAR(100) NOT NULL,
    title VARCHAR(220) NULL,
    content MEDIUMTEXT NULL,
    data_json JSON NULL,
    page_hint VARCHAR(80) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_block_instances_offer (offer_id),
    INDEX idx_offer_block_instances_block (block_id),
    CONSTRAINT fk_offer_block_instances_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_block_instances_block FOREIGN KEY (block_id) REFERENCES offer_blocks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    location_role ENUM('pickup','delivery','both') NOT NULL DEFAULT 'delivery',
    name VARCHAR(180) NULL,
    street VARCHAR(180) NULL,
    zip VARCHAR(20) NULL,
    city VARCHAR(120) NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'AT',
    contact_name VARCHAR(160) NULL,
    time_window VARCHAR(120) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_offer_locations_offer (offer_id),
    CONSTRAINT fk_offer_locations_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_surcharge_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    calculation_type ENUM('fixed','percent','table','text') NOT NULL DEFAULT 'text',
    default_value DECIMAL(12,4) NULL,
    unit VARCHAR(60) NULL,
    is_central TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_surcharge_types (code, name, description, calculation_type, default_value, unit, sort_order, created_at, updated_at) VALUES
('delivery_time', 'Lieferzeiten', 'Definition der Lieferzeiten.', 'text', NULL, NULL, 10, NOW(), NOW()),
('transit_time', 'Laufzeiten', 'Definition der Laufzeiten.', 'text', NULL, NULL, 20, NOW(), NOW()),
('additional_costs', 'Mehrkosten', 'Allgemeine Mehrkosten.', 'text', NULL, NULL, 30, NOW(), NOW()),
('toll', 'Mautzuschläge', 'Mautbezogene Zuschläge.', 'percent', NULL, '%', 40, NOW(), NOW()),
('additional_services', 'Zusatzleistungen', 'Zusätzliche Leistungen.', 'text', NULL, NULL, 50, NOW(), NOW()),
('swap_fees', 'Tauschgebühren', 'Tausch-/Palettengebühren.', 'fixed', NULL, 'EUR', 60, NOW(), NOW()),
('length_surcharge', 'Längenzuschläge', 'Zuschläge für Überlängen.', 'fixed', NULL, 'EUR', 70, NOW(), NOW()),
('hazardous_goods', 'Gefahrgutzuschläge', 'Zuschläge für Gefahrgut.', 'fixed', NULL, 'EUR', 80, NOW(), NOW()),
('svs_insurance', 'SVS-Versicherung', 'SVS-/Transportversicherung.', 'percent', NULL, '%', 90, NOW(), NOW()),
('fuel_surcharge', 'Treibstoffzuschläge', 'Zentral verwaltete Treibstoffzuschläge.', 'table', NULL, '%', 100, NOW(), NOW());

CREATE TABLE IF NOT EXISTS offer_fuel_surcharge_table (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    valid_from DATE NOT NULL,
    valid_to DATE NULL,
    diesel_price_from DECIMAL(10,4) NULL,
    diesel_price_to DECIMAL(10,4) NULL,
    surcharge_percent DECIMAL(7,4) NOT NULL,
    source_url VARCHAR(500) NULL,
    adjustment_timing VARCHAR(220) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_fuel_surcharge_valid (valid_from, valid_to),
    INDEX idx_fuel_surcharge_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('fuel_price_monitor_url', 'https://www.bmaw.gv.at/Themen/Wirtschaftsstandort-Oesterreich/Benzinpreismonitor.html', 'text', 'Benzinpreismonitor URL', 'Link zum Benzinpreismonitor des Bundesministeriums für Wirtschaft und Arbeit', 1, NOW(), NOW()),
('fuel_adjustment_timing', 'Preisanpassung gemäß aktueller Treibstoffzuschlagstabelle.', 'text', 'Zeitpunkt der Preisanpassung', 'Standardtext für die Preisanpassung', 1, NOW(), NOW()),
('default_offer_validity_text', 'Dieses Angebot ist, sofern nicht anders angegeben, 14 Tage gültig.', 'text', 'Angebotsgültigkeit Text', 'Standardtext für die Angebotsgültigkeit', 1, NOW(), NOW()),
('default_offer_terms', 'Offert- und Übernahmebedingungen werden zentral verwaltet.', 'text', 'Offert- und Übernahmebedingungen', 'Zentraler Standardtext für Angebotsbedingungen', 1, NOW(), NOW());

CREATE TABLE IF NOT EXISTS wenzel_contact_departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wenzel_contact_departments (id, name, sort_order, is_active, created_at, updated_at) VALUES
(1, 'Innendienst', 10, 1, NOW(), NOW()),
(2, 'Außendienst', 20, 1, NOW(), NOW()),
(3, 'Disposition', 30, 1, NOW(), NOW()),
(4, 'Abrechnung', 40, 1, NOW(), NOW());

CREATE TABLE IF NOT EXISTS wenzel_contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id INT UNSIGNED NULL,
    name VARCHAR(180) NOT NULL,
    role_title VARCHAR(180) NULL,
    email VARCHAR(180) NULL,
    phone VARCHAR(80) NULL,
    mobile VARCHAR(80) NULL,
    signature_text TEXT NULL,
    is_sales TINYINT(1) NOT NULL DEFAULT 0,
    is_processor TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_wenzel_contacts_department (department_id),
    CONSTRAINT fk_wenzel_contacts_department FOREIGN KEY (department_id) REFERENCES wenzel_contact_departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_contact_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    assignment_role ENUM('processor','sales','contact','signature') NOT NULL DEFAULT 'contact',
    show_on_offer TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_offer_contact_role (offer_id, contact_id, assignment_role),
    CONSTRAINT fk_offer_contact_assignments_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_contact_assignments_contact FOREIGN KEY (contact_id) REFERENCES wenzel_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
