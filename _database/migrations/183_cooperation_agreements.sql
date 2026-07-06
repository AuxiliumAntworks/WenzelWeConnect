CREATE TABLE IF NOT EXISTS cooperation_agreements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agreement_number VARCHAR(60) NOT NULL UNIQUE,
    offer_id INT UNSIGNED NOT NULL,
    original_offer_number VARCHAR(60) NOT NULL,
    intro_text LONGTEXT NULL,
    customer_contact_id INT UNSIGNED NULL,
    customer_signatory_name VARCHAR(255) NOT NULL,
    wenzel_contact_id INT UNSIGNED NULL,
    wenzel_signatory_name VARCHAR(255) NOT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_cooperation_offer (offer_id),
    INDEX idx_cooperation_created (created_at),
    CONSTRAINT fk_cooperation_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('cooperation_number_format', 'KV{yy}-{number:5}', 'text', 'Format Kooperationsvereinbarung', 'Eigener Nummernkreis für Kooperationsvereinbarungen. Variablen: {yy}, {yyyy}, {number}, {number:5}.', 1, NOW(), NOW()),
('cooperation_number_next', '1', 'number', 'Nächste Kooperationsvereinbarung', 'Nächste laufende Nummer für Kooperationsvereinbarungen.', 1, NOW(), NOW()),
('cooperation_intro_template', 'Sehr geehrte Damen und Herren,\n\nauf Basis des angenommenen Angebots {offer_number} halten wir die nachfolgende Kooperationsvereinbarung fest. Die Leistungen, Konditionen und Rahmenbedingungen ergeben sich aus den folgenden Vereinbarungsbestandteilen.', 'textarea', 'Einleitung Kooperationsvereinbarung', 'Standard-Einleitung für aus Angeboten erzeugte Kooperationsvereinbarungen.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW();
