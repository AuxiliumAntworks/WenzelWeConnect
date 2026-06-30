-- v1338: Wiedervorlagen als eigenständige Outlook-Ereignisse im Kalender Wenzel WeLead
CREATE TABLE IF NOT EXISTS lead_follow_up_outlook_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id BIGINT UNSIGNED NOT NULL,
    source_type VARCHAR(20) NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    responsible_user_id BIGINT UNSIGNED NOT NULL,
    follow_up_at DATETIME NOT NULL,
    calendar_id VARCHAR(255) NULL,
    outlook_event_id VARCHAR(255) NULL,
    outlook_event_modified_at DATETIME NULL,
    sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced',
    sync_error TEXT NULL,
    last_synced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lead_follow_up_source (source_type,source_id),
    KEY idx_lead_follow_up_lead (lead_id),
    KEY idx_lead_follow_up_user (responsible_user_id,follow_up_at),
    KEY idx_lead_follow_up_outlook (calendar_id,outlook_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
