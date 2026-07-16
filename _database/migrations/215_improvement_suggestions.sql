-- Verbesserungsvorschläge aus der zentralen Admin-Fußzeile.
-- Der Seitenlink und optionale Screenshot dokumentieren den Aufrufkontext.

CREATE TABLE IF NOT EXISTS improvement_suggestions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(190) NULL,
    user_email VARCHAR(190) NULL,
    category ENUM('improvement','bug','usability','other') NOT NULL DEFAULT 'improvement',
    subject VARCHAR(190) NOT NULL,
    description TEXT NOT NULL,
    page_url VARCHAR(2000) NOT NULL,
    page_path VARCHAR(1000) NULL,
    screenshot_path VARCHAR(1000) NULL,
    screenshot_mime VARCHAR(100) NULL,
    screenshot_size BIGINT UNSIGNED NULL,
    screenshot_sha256 CHAR(64) NULL,
    client_ip VARCHAR(45) NULL,
    user_agent VARCHAR(1000) NULL,
    client_metadata_json JSON NULL,
    status ENUM('new','in_progress','done','rejected') NOT NULL DEFAULT 'new',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_improvement_suggestions_status_time (status, created_at),
    INDEX idx_improvement_suggestions_user_time (user_id, created_at),
    CONSTRAINT fk_improvement_suggestions_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
