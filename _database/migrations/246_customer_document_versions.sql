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
