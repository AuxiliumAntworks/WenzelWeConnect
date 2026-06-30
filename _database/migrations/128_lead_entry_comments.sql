CREATE TABLE IF NOT EXISTS lead_entry_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_entry_id BIGINT UNSIGNED NOT NULL,
    lead_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    comment_text LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_lead_entry_comments_entry (lead_entry_id, created_at, id),
    INDEX idx_lead_entry_comments_lead (lead_id, created_at, id),
    INDEX idx_lead_entry_comments_user (user_id),
    CONSTRAINT fk_lead_entry_comments_entry FOREIGN KEY (lead_entry_id) REFERENCES lead_entries(id) ON DELETE CASCADE,
    CONSTRAINT fk_lead_entry_comments_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
