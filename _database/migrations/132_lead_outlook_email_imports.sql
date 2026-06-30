CREATE TABLE IF NOT EXISTS lead_email_imports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    graph_message_id VARCHAR(255) NOT NULL,
    internet_message_id VARCHAR(500) NULL,
    mail_subject VARCHAR(500) NULL,
    mail_from VARCHAR(500) NULL,
    mail_to LONGTEXT NULL,
    mail_cc LONGTEXT NULL,
    mail_date DATETIME NULL,
    body_preview TEXT NULL,
    body_html LONGTEXT NULL,
    body_text LONGTEXT NULL,
    attachment_count INT UNSIGNED NOT NULL DEFAULT 0,
    imported_at DATETIME NOT NULL,
    UNIQUE KEY uq_lead_email_imports_lead_graph (lead_id, graph_message_id),
    INDEX idx_lead_email_imports_lead (lead_id, imported_at, id),
    INDEX idx_lead_email_imports_user (user_id, imported_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lead_documents' AND COLUMN_NAME = 'source_type'
);
SET @sql := IF(@col_exists = 0, 'ALTER TABLE lead_documents ADD COLUMN source_type VARCHAR(60) NULL AFTER storage_path', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lead_documents' AND COLUMN_NAME = 'source_email_import_id'
);
SET @sql := IF(@col_exists = 0, 'ALTER TABLE lead_documents ADD COLUMN source_email_import_id BIGINT UNSIGNED NULL AFTER source_type', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lead_documents' AND COLUMN_NAME = 'source_meta_json'
);
SET @sql := IF(@col_exists = 0, 'ALTER TABLE lead_documents ADD COLUMN source_meta_json LONGTEXT NULL AFTER source_email_import_id', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
