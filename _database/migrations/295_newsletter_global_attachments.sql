-- Zentral wiederverwendbare Newsletter-Anhänge mit kampagnenbezogener Auswahl.

CREATE TABLE IF NOT EXISTS newsletter_global_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    display_name VARCHAR(190) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    public_token CHAR(64) NOT NULL,
    mime_type VARCHAR(190) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    archived_at DATETIME NULL,
    archived_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_global_attachment_token (public_token),
    KEY idx_newsletter_global_attachment_active (is_active, archived_at),
    CONSTRAINT fk_newsletter_global_attachment_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_global_attachment_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_global_attachment_archived_by FOREIGN KEY (archived_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_campaign_global_attachments (
    campaign_id BIGINT UNSIGNED NOT NULL,
    attachment_id BIGINT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (campaign_id, attachment_id),
    KEY idx_newsletter_campaign_global_attachment (attachment_id),
    CONSTRAINT fk_newsletter_campaign_global_campaign FOREIGN KEY (campaign_id) REFERENCES newsletter_campaigns(id) ON DELETE CASCADE,
    CONSTRAINT fk_newsletter_campaign_global_attachment FOREIGN KEY (attachment_id) REFERENCES newsletter_global_attachments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_newsletter_campaign_global_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
