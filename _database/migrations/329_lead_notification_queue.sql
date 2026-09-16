CREATE TABLE IF NOT EXISTS lead_notification_queue (
    lead_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(254) NOT NULL,
    recipient_user_id INT UNSIGNED NOT NULL,
    event VARCHAR(64) NOT NULL,
    actor_id INT UNSIGNED NULL,
    payload_json LONGTEXT NOT NULL,
    changes_json LONGTEXT NOT NULL,
    due_at DATETIME NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    PRIMARY KEY (lead_id, recipient_email),
    KEY idx_lead_notification_due (due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
