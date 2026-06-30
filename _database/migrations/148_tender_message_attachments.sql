-- v1248: Chatantworten in Ausschreibungs-Preisanfragen mit Dokumentenupload
CREATE TABLE IF NOT EXISTS tender_price_request_message_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    request_id BIGINT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_tender_msg_attach_message (message_id, created_at, id),
    INDEX idx_tender_msg_attach_request (request_id, created_at, id),
    INDEX idx_tender_msg_attach_tender (tender_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
