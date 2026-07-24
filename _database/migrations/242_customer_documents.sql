CREATE TABLE IF NOT EXISTS customer_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    customer_contact_id INT UNSIGNED NULL,
    offer_id INT UNSIGNED NULL,
    document_number VARCHAR(80) NULL,
    document_year SMALLINT UNSIGNED NULL,
    document_sequence INT UNSIGNED NULL,
    document_type ENUM('letter','upload') NOT NULL DEFAULT 'upload',
    title VARCHAR(255) NOT NULL,
    subject VARCHAR(500) NULL,
    body_html LONGTEXT NULL,
    document_date DATE NULL,
    original_name VARCHAR(255) NULL,
    stored_name VARCHAR(255) NULL,
    mime_type VARCHAR(150) NULL,
    file_size BIGINT UNSIGNED NULL,
    storage_path VARCHAR(1000) NULL,
    status ENUM('draft','internal_review','approved','released','rejected','revoked') NOT NULL DEFAULT 'draft',
    approval_mode ENUM('all','any') NOT NULL DEFAULT 'all',
    public_token CHAR(64) NULL,
    public_enabled TINYINT(1) NOT NULL DEFAULT 0,
    released_at DATETIME NULL,
    released_by INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_documents_number (document_number),
    UNIQUE KEY uq_customer_documents_token (public_token),
    KEY idx_customer_documents_customer (customer_id, created_at),
    KEY idx_customer_documents_offer (offer_id),
    KEY idx_customer_documents_status (status, updated_at),
    CONSTRAINT fk_customer_documents_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_documents_contact FOREIGN KEY (customer_contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
    CONSTRAINT fk_customer_documents_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_attachments (
    document_id BIGINT UNSIGNED NOT NULL,
    attachment_document_id BIGINT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (document_id, attachment_document_id),
    CONSTRAINT fk_customer_document_attachment_document FOREIGN KEY (document_id) REFERENCES customer_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_document_attachment_file FOREIGN KEY (attachment_document_id) REFERENCES customer_documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    approver_user_id INT UNSIGNED NOT NULL,
    status ENUM('pending','approved','rejected','not_required') NOT NULL DEFAULT 'pending',
    comment TEXT NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_document_approver (document_id, approver_user_id),
    KEY idx_customer_document_approvals_user (approver_user_id, status),
    CONSTRAINT fk_customer_document_approval_document FOREIGN KEY (document_id) REFERENCES customer_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_document_approval_user FOREIGN KEY (approver_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    change_type ENUM('baseline','save','restore') NOT NULL DEFAULT 'save',
    source_version_number INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_document_version (document_id, version_number),
    KEY idx_customer_document_versions_created (document_id, created_at),
    CONSTRAINT fk_customer_document_version_document FOREIGN KEY (document_id) REFERENCES customer_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_document_version_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_pdf_password_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    password_hash VARCHAR(255) NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at DATETIME NOT NULL,
    KEY idx_customer_document_pdf_password_changed (changed_at),
    CONSTRAINT fk_customer_document_pdf_password_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_access_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    customer_contact_id INT UNSIGNED NULL,
    client_ip VARCHAR(64) NULL,
    proxy_ip VARCHAR(64) NULL,
    user_agent VARCHAR(1000) NULL,
    accept_language VARCHAR(255) NULL,
    referrer VARCHAR(1000) NULL,
    filename VARCHAR(255) NULL,
    file_size BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_customer_document_access (document_id, created_at),
    CONSTRAINT fk_customer_document_access_document FOREIGN KEY (document_id) REFERENCES customer_documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    user_id INT UNSIGNED NULL,
    recipient_email VARCHAR(255) NULL,
    comment TEXT NULL,
    metadata_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_customer_document_events (document_id, created_at),
    CONSTRAINT fk_customer_document_event_document FOREIGN KEY (document_id) REFERENCES customer_documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('customer_document_letterhead_path', '', 'text', 'Briefpapier für Kundendokumente', 'PDF-Briefpapier für DIN-Anschreiben.', 1, NOW(), NOW()),
('customer_document_place', 'Werndorf', 'text', 'Ort für Kundendokumente', 'Ort vor dem Ausgabedatum.', 1, NOW(), NOW()),
('customer_document_pdf_owner_password_encrypted', '', 'text', 'Kundendokumente: PDF-Schutzkennwort', 'Verschlüsseltes Eigentümerkennwort gegen die Bearbeitung generierter PDFs.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);
