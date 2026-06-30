CREATE TABLE IF NOT EXISTS lead_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    entry_text LONGTEXT NOT NULL,
    result_code VARCHAR(40) NULL,
    follow_up_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_lead_entries_lead (lead_id, created_at, id),
    INDEX idx_lead_entries_user (user_id),
    CONSTRAINT fk_lead_entries_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
