CREATE TABLE IF NOT EXISTS customer_document_pdf_password_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    password_hash VARCHAR(255) NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at DATETIME NOT NULL,
    KEY idx_customer_document_pdf_password_changed (changed_at),
    CONSTRAINT fk_customer_document_pdf_password_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('customer_document_pdf_owner_password_encrypted', '', 'text', 'Kundendokumente: PDF-Schutzkennwort', 'Verschlüsseltes Eigentümerkennwort gegen die Bearbeitung generierter PDFs.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);
