-- LEAD-005 / LEAD-006: Microsoft Graph Kalender-Synchronisierung
CREATE TABLE IF NOT EXISTS user_m365_calendar_connections (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, microsoft_email VARCHAR(190) NULL,
 access_token MEDIUMTEXT NULL, refresh_token MEDIUMTEXT NULL, token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
 calendar_id VARCHAR(255) NULL, calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel Offer', connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
 last_error TEXT NULL, connected_at DATETIME NULL, last_synced_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_user_m365_calendar_user(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE leads
 ADD COLUMN IF NOT EXISTS outlook_calendar_id VARCHAR(255) NULL AFTER metadata_json,
 ADD COLUMN IF NOT EXISTS outlook_event_id VARCHAR(255) NULL AFTER outlook_calendar_id,
 ADD COLUMN IF NOT EXISTS outlook_sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced' AFTER outlook_event_id,
 ADD COLUMN IF NOT EXISTS outlook_last_synced_at DATETIME NULL AFTER outlook_sync_status,
 ADD COLUMN IF NOT EXISTS outlook_sync_error TEXT NULL AFTER outlook_last_synced_at;
