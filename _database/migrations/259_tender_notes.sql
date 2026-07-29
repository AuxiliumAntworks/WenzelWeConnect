CREATE TABLE IF NOT EXISTS tender_notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NULL,
    status_code VARCHAR(30) NOT NULL DEFAULT 'note',
    body_html MEDIUMTEXT NOT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    INDEX idx_tender_notes_tender (tender_id, created_at, id),
    INDEX idx_tender_notes_status (tender_id, status_code, created_at),
    INDEX idx_tender_notes_document (document_id),
    INDEX idx_tender_notes_creator (created_by),
    INDEX idx_tender_notes_updater (updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tender_note_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    note_id BIGINT UNSIGNED NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_note_images_tender (tender_id, created_at, id),
    INDEX idx_tender_note_images_note (note_id, id),
    INDEX idx_tender_note_images_uploader (uploaded_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
