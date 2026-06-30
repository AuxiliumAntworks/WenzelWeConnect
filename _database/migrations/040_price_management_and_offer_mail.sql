-- v149: Zentrales Preisbearbeitungstool und Angebots-Mailversand
-- Idempotent: kann gefahrlos mehrfach ausgeführt werden.

INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.price_adjustments', 'Preiswartung verwalten', 'offers', NOW(), NOW()),
('offers.mail', 'Angebote per E-Mail versenden', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.price_adjustments','offers.mail');

CREATE TABLE IF NOT EXISTS price_adjustment_runs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    adjustment_percent DECIMAL(8,3) NOT NULL DEFAULT 0.000,
    scope ENUM('all','matrix','blocks','offers','svs') NOT NULL DEFAULT 'all',
    country_code CHAR(2) NULL,
    tariff_set_id INT UNSIGNED NULL,
    apply_to_matrices TINYINT(1) NOT NULL DEFAULT 1,
    apply_to_block_defaults TINYINT(1) NOT NULL DEFAULT 1,
    apply_to_offer_blocks TINYINT(1) NOT NULL DEFAULT 0,
    apply_to_offer_freight_lines TINYINT(1) NOT NULL DEFAULT 0,
    apply_to_svs TINYINT(1) NOT NULL DEFAULT 1,
    round_to_decimals TINYINT UNSIGNED NOT NULL DEFAULT 2,
    note TEXT NULL,
    affected_matrices INT UNSIGNED NOT NULL DEFAULT 0,
    affected_matrix_prices INT UNSIGNED NOT NULL DEFAULT 0,
    affected_block_defaults INT UNSIGNED NOT NULL DEFAULT 0,
    affected_offer_blocks INT UNSIGNED NOT NULL DEFAULT 0,
    affected_offer_freight_lines INT UNSIGNED NOT NULL DEFAULT 0,
    affected_svs_rows INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_price_adjustment_runs_created (created_at),
    INDEX idx_price_adjustment_runs_country (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS price_adjustment_run_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    item_type VARCHAR(80) NOT NULL,
    item_id INT UNSIGNED NULL,
    old_value DECIMAL(14,4) NULL,
    new_value DECIMAL(14,4) NULL,
    description VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_price_adjustment_run_items_run (run_id),
    CONSTRAINT fk_price_adjustment_run_items_run FOREIGN KEY (run_id) REFERENCES price_adjustment_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_mail_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    sent_by INT UNSIGNED NULL,
    to_email VARCHAR(255) NOT NULL,
    cc_email VARCHAR(500) NULL,
    bcc_email VARCHAR(500) NULL,
    reply_to_email VARCHAR(255) NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NULL,
    attachment_filename VARCHAR(255) NULL,
    status ENUM('sent','failed') NOT NULL DEFAULT 'sent',
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_offer_mail_log_offer (offer_id),
    INDEX idx_offer_mail_log_created (created_at),
    CONSTRAINT fk_offer_mail_log_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_mail_from_email', 'angebote@wenzel-logistics.com', 'email', 'Absender E-Mail Angebote', 'Technische Absenderadresse für Angebotsmails', 1, NOW(), NOW()),
('offer_mail_from_name', 'Wenzel Logistics', 'text', 'Absendername Angebote', 'Absendername für Angebotsmails', 1, NOW(), NOW()),
('offer_mail_default_subject', 'Ihr Angebot {{offer_number}}', 'text', 'Standard-Betreff Angebotsmail', 'Platzhalter: {{offer_number}}, {{customer_name}}, {{offer_title}}', 1, NOW(), NOW()),
('offer_mail_default_body', 'Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {{offer_number}} als PDF.\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\n{{user_name}}', 'textarea', 'Standard-Text Angebotsmail', 'Platzhalter: {{offer_number}}, {{customer_name}}, {{offer_title}}, {{user_name}}', 1, NOW(), NOW());
