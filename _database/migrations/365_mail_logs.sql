-- Message contents and attachments are archived privately in storage/mail-log.
-- This index is rebuildable and deliberately has no cascading user/tenant FK.
CREATE TABLE IF NOT EXISTS mail_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    log_key CHAR(39) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    user_id BIGINT UNSIGNED NULL,
    tenant_id BIGINT UNSIGNED NULL,
    transport VARCHAR(40) NOT NULL,
    status VARCHAR(20) NOT NULL,
    from_email TEXT NOT NULL,
    subject TEXT NOT NULL,
    recipients MEDIUMTEXT NOT NULL,
    UNIQUE KEY uq_mail_log_key (log_key),
    KEY idx_mail_log_status (status, id),
    KEY idx_mail_log_tenant (tenant_id, id),
    KEY idx_mail_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
