-- KAL-007, KAL-042, KAL-090, KAL-006, KAL-015
-- Mustertexte, globale Variablen, Textausrichtung und sprechende Bausteintitel.

CREATE TABLE IF NOT EXISTS offer_text_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    block_id INT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    freight_type VARCHAR(40) NOT NULL DEFAULT 'general',
    content MEDIUMTEXT NOT NULL,
    text_align ENUM('left','justify','center','right') NOT NULL DEFAULT 'left',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_offer_text_templates_block (block_id),
    INDEX idx_offer_text_templates_freight (freight_type),
    INDEX idx_offer_text_templates_active (is_active),
    CONSTRAINT fk_offer_text_templates_block FOREIGN KEY (block_id) REFERENCES offer_blocks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS global_text_variables (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    variable_key VARCHAR(120) NOT NULL UNIQUE,
    label VARCHAR(180) NOT NULL,
    variable_value TEXT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_global_text_variables_active (is_active),
    INDEX idx_global_text_variables_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS default_text_align ENUM('left','justify','center','right') NOT NULL DEFAULT 'left' AFTER default_content;

INSERT IGNORE INTO global_text_variables (variable_key, label, variable_value, description, is_active, sort_order, created_at, updated_at) VALUES
('company.name', 'Unternehmen', 'Wenzel Logistics', 'Firmenname für Textbausteine und Mailvorlagen.', 1, 10, NOW(), NOW()),
('company.website', 'Website', 'www.wenzel-logistics.com', 'Website für Textbausteine und Mailvorlagen.', 1, 20, NOW(), NOW()),
('system.name', 'Systemname', 'Wenzel Kalkulation', 'Name des Systems für interne Vorlagen.', 1, 30, NOW(), NOW());

INSERT IGNORE INTO offer_text_templates (title, freight_type, content, text_align, is_default, is_active, sort_order, created_at, updated_at) VALUES
('Allgemein – Angebotsabschluss', 'general', 'Dieses Angebot wurde auf Basis der derzeit vorliegenden Informationen erstellt. Änderungen der Leistungsdaten, Termine oder Mengen können eine Anpassung der Konditionen erforderlich machen.', 'justify', 0, 1, 100, NOW(), NOW()),
('Schiff – Containerentladung', 'sea', 'Die Containerentladung erfolgt durch den Empfänger und ist innerhalb von 2 Stunden nach Bereitstellung abzuschließen.', 'justify', 0, 1, 200, NOW(), NOW()),
('Schiff – Gültigkeit Verschiffungsdatum', 'sea', 'Gültig bis {offer.valid_until}, bezogen auf das Verschiffungsdatum.', 'justify', 0, 1, 210, NOW(), NOW()),
('Schiff – Demurrage / Detention', 'sea', 'Etwaige Demurrage-, Detention-, Standgeld- oder Lagerkosten sind nicht inkludiert und werden nach Aufwand weiterverrechnet.', 'justify', 0, 1, 220, NOW(), NOW());
