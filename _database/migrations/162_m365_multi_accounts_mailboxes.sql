-- v1352: Mehrere Microsoft-Konten und lesbare Postfächer je Benutzer.
CREATE TABLE IF NOT EXISTS user_m365_connections (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    tenant_id VARCHAR(100) NOT NULL DEFAULT '',
    microsoft_user_id VARCHAR(190) NOT NULL,
    microsoft_email VARCHAR(190) NOT NULL,
    display_name VARCHAR(190) NULL,
    access_token_cipher MEDIUMTEXT NULL,
    refresh_token_cipher MEDIUMTEXT NULL,
    token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
    granted_scopes TEXT NULL,
    connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
    is_default_mail TINYINT(1) NOT NULL DEFAULT 0,
    is_default_calendar TINYINT(1) NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    connected_at DATETIME NULL,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_m365_connection_identity (user_id,tenant_id,microsoft_user_id),
    KEY idx_user_m365_connections_user (user_id,connection_status,is_default_mail,is_default_calendar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_m365_mailboxes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    connection_id BIGINT UNSIGNED NOT NULL,
    mailbox_address VARCHAR(190) NOT NULL,
    display_name VARCHAR(190) NULL,
    mailbox_type VARCHAR(30) NOT NULL DEFAULT 'personal',
    can_read TINYINT(1) NOT NULL DEFAULT 1,
    can_read_attachments TINYINT(1) NOT NULL DEFAULT 1,
    can_mark_read TINYINT(1) NOT NULL DEFAULT 0,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    verification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    verified_at DATETIME NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_m365_mailbox (connection_id,mailbox_address),
    KEY idx_user_m365_mailboxes_connection (connection_id,is_enabled,can_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_m365_mail_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    default_connection_id BIGINT UNSIGNED NULL,
    default_mailbox_id BIGINT UNSIGNED NULL,
    default_folder_id VARCHAR(255) NULL,
    default_folder_name VARCHAR(190) NULL,
    remember_last_selection TINYINT(1) NOT NULL DEFAULT 1,
    last_connection_id BIGINT UNSIGNED NULL,
    last_mailbox_id BIGINT UNSIGNED NULL,
    last_folder_id VARCHAR(255) NULL,
    last_folder_name VARCHAR(190) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS source_connection_id BIGINT UNSIGNED NULL AFTER user_id;
ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS source_mailbox_id BIGINT UNSIGNED NULL AFTER source_connection_id;
ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS source_folder_id VARCHAR(255) NULL AFTER source_mailbox_id;
ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS source_mailbox_address VARCHAR(190) NULL AFTER source_folder_id;
ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS conversation_id VARCHAR(255) NULL AFTER internet_message_id;

-- Versandidentitäten je Postfach und Benutzerpräferenzen.
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS can_send TINYINT(1) NOT NULL DEFAULT 0 AFTER can_mark_read;
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS send_mode VARCHAR(30) NOT NULL DEFAULT 'own' AFTER can_send;
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS is_default_sender TINYINT(1) NOT NULL DEFAULT 0 AFTER send_mode;
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS reply_to_address VARCHAR(190) NULL AFTER is_default_sender;
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS last_send_at DATETIME NULL AFTER reply_to_address;
ALTER TABLE user_m365_mailboxes ADD COLUMN IF NOT EXISTS last_send_error TEXT NULL AFTER last_send_at;
UPDATE user_m365_mailboxes SET can_send=1, send_mode='own' WHERE mailbox_type='personal';

ALTER TABLE user_m365_mail_preferences ADD COLUMN IF NOT EXISTS default_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_folder_name;
ALTER TABLE user_m365_mail_preferences ADD COLUMN IF NOT EXISTS last_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_sender_mailbox_id;

ALTER TABLE offer_mail_log ADD COLUMN IF NOT EXISTS sender_connection_id BIGINT UNSIGNED NULL;
ALTER TABLE offer_mail_log ADD COLUMN IF NOT EXISTS sender_mailbox_id BIGINT UNSIGNED NULL;
ALTER TABLE offer_mail_log ADD COLUMN IF NOT EXISTS from_email VARCHAR(190) NULL;
ALTER TABLE lead_mail_log ADD COLUMN IF NOT EXISTS sender_connection_id BIGINT UNSIGNED NULL;
ALTER TABLE lead_mail_log ADD COLUMN IF NOT EXISTS sender_mailbox_id BIGINT UNSIGNED NULL;
ALTER TABLE lead_mail_log ADD COLUMN IF NOT EXISTS from_email VARCHAR(190) NULL;
