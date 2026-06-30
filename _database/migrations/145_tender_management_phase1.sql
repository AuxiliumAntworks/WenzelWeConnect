-- v1237 Tender Management / Ausschreibungen Phase 1
-- Tabellen werden zusätzlich zur Laufzeit defensiv per wenzel_tender_schema_ensure() angelegt.

CREATE TABLE IF NOT EXISTS tenders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    customer_contact_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    tender_link TEXT NULL,
    status_code VARCHAR(40) NOT NULL DEFAULT 'draft',
    priority_code VARCHAR(30) NOT NULL DEFAULT 'normal',
    submission_deadline DATETIME NULL,
    reminder_days_before INT UNSIGNED NOT NULL DEFAULT 3,
    owner_user_id INT UNSIGNED NULL,
    processor_contact_id INT UNSIGNED NULL,
    sales_contact_id INT UNSIGNED NULL,
    description MEDIUMTEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_tenders_customer (customer_id),
    INDEX idx_tenders_status_deadline (status_code, submission_deadline),
    INDEX idx_tenders_owner (owner_user_id),
    INDEX idx_tenders_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    document_group VARCHAR(30) NOT NULL DEFAULT 'original',
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    version_no INT UNSIGNED NOT NULL DEFAULT 1,
    note TEXT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_documents_tender (tender_id, document_group, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_price_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    request_type VARCHAR(50) NOT NULL DEFAULT 'price_request',
    reference_text VARCHAR(190) NOT NULL,
    assigned_contact_id INT UNSIGNED NULL,
    assigned_user_id INT UNSIGNED NULL,
    status_code VARCHAR(40) NOT NULL DEFAULT 'open',
    internal_due_at DATETIME NULL,
    description MEDIUMTEXT NULL,
    access_token VARCHAR(96) NOT NULL,
    created_by INT UNSIGNED NULL,
    accepted_message_id BIGINT UNSIGNED NULL,
    accepted_by INT UNSIGNED NULL,
    accepted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tender_request_token (access_token),
    INDEX idx_tender_price_requests_tender (tender_id, status_code, internal_due_at),
    INDEX idx_tender_price_requests_contact (assigned_contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_price_request_documents (
    request_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (request_id, document_id),
    INDEX idx_tender_request_docs_document (document_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_price_request_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id BIGINT UNSIGNED NOT NULL,
    sender_user_id INT UNSIGNED NULL,
    sender_contact_id INT UNSIGNED NULL,
    sender_name VARCHAR(190) NULL,
    sender_email VARCHAR(190) NULL,
    message_text MEDIUMTEXT NOT NULL,
    is_result TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_messages_request (request_id, created_at, id),
    INDEX idx_tender_messages_result (request_id, is_result)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_reminders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    reminder_type VARCHAR(40) NOT NULL DEFAULT 'deadline',
    sent_to VARCHAR(255) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'planned',
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_reminders_tender (tender_id, reminder_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_activity_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    message TEXT NULL,
    metadata_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_activity_tender (tender_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_mail_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    request_id BIGINT UNSIGNED NULL,
    sent_by INT UNSIGNED NULL,
    to_email TEXT NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body LONGTEXT NULL,
    status VARCHAR(30) NOT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_mail_log_tender (tender_id, created_at, id),
    INDEX idx_tender_mail_log_request (request_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
