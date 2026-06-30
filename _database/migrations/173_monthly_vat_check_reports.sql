-- v1394: Monatliche UID-/VIES-Prüfung aller Unternehmen mit UID und Prüfbericht.


SET @wz_schema := DATABASE();
SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_vat_checks' AND COLUMN_NAME='check_source'),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD COLUMN `check_source` VARCHAR(40) NULL AFTER `raw_json`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_vat_checks' AND COLUMN_NAME='source_import_id'),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD COLUMN `source_import_id` BIGINT UNSIGNED NULL AFTER `check_source`'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@wz_schema AND TABLE_NAME='customer_vat_checks' AND INDEX_NAME='idx_customer_vat_checks_import'),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD INDEX `idx_customer_vat_checks_import` (`check_source`,`source_import_id`)'
);
PREPARE wz_stmt FROM @wz_sql; EXECUTE wz_stmt; DEALLOCATE PREPARE wz_stmt;

CREATE TABLE IF NOT EXISTS monthly_vat_check_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    run_month CHAR(7) NOT NULL,
    trigger_source VARCHAR(20) NOT NULL DEFAULT 'cron',
    status VARCHAR(40) NOT NULL DEFAULT 'running',
    total_customers INT UNSIGNED NOT NULL DEFAULT 0,
    checked_customers INT UNSIGNED NOT NULL DEFAULT 0,
    valid_count INT UNSIGNED NOT NULL DEFAULT 0,
    invalid_count INT UNSIGNED NOT NULL DEFAULT 0,
    unavailable_count INT UNSIGNED NOT NULL DEFAULT 0,
    not_supported_count INT UNSIGNED NOT NULL DEFAULT 0,
    warning_count INT UNSIGNED NOT NULL DEFAULT 0,
    critical_count INT UNSIGNED NOT NULL DEFAULT 0,
    limited_count INT UNSIGNED NOT NULL DEFAULT 0,
    error_count INT UNSIGNED NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    report_mail_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    report_mail_recipients TEXT NULL,
    report_mail_sent_at DATETIME NULL,
    report_mail_error TEXT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_monthly_vat_runs_month (run_month, status),
    INDEX idx_monthly_vat_runs_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monthly_vat_check_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    run_id BIGINT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    customer_number VARCHAR(80) NULL,
    customer_name VARCHAR(255) NOT NULL,
    customer_status VARCHAR(30) NULL,
    uid_input VARCHAR(64) NOT NULL,
    uid_checked VARCHAR(64) NULL,
    check_status VARCHAR(30) NOT NULL,
    is_valid TINYINT(1) NOT NULL DEFAULT 0,
    check_ok TINYINT(1) NOT NULL DEFAULT 0,
    comparison_status VARCHAR(24) NULL,
    name_match_score INT NULL,
    address_match_score INT NULL,
    name_match_status VARCHAR(24) NULL,
    address_match_status VARCHAR(24) NULL,
    system_name VARCHAR(255) NULL,
    system_address TEXT NULL,
    vies_name VARCHAR(255) NULL,
    vies_address TEXT NULL,
    message VARCHAR(500) NULL,
    checked_at DATETIME NOT NULL,
    raw_json MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_monthly_vat_run_customer (run_id, customer_id),
    INDEX idx_monthly_vat_rows_run_status (run_id, check_status),
    INDEX idx_monthly_vat_rows_customer (customer_id),
    INDEX idx_monthly_vat_rows_comparison (run_id, comparison_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES
('monthly_vat_check_enabled','0','bool','Monatliche UID-Prüfung aktiv','Prüft einmal pro Monat alle Unternehmen mit hinterlegter UID über VIES.',1,NOW(),NOW()),
('monthly_vat_check_day','1','number','Monatliche UID-Prüfung: Tag','Kalendertag 1 bis 28, ab dem der monatliche Cronlauf ausgeführt werden darf.',1,NOW(),NOW()),
('monthly_vat_check_report_user_ids','[]','json','Monatliche UID-Prüfung: interne Empfänger','Benutzer-IDs der internen Berichtsempfänger.',1,NOW(),NOW()),
('monthly_vat_check_report_extra_emails','','text','Monatliche UID-Prüfung: zusätzliche Empfänger','Zusätzliche E-Mail-Adressen für den monatlichen Prüfbericht.',1,NOW(),NOW()),
('monthly_vat_check_report_subject','Monatliche UID-Prüfung {month}: {status}','text','Monatliche UID-Prüfung: Betreff','Platzhalter: {month}, {status}, {valid}, {invalid}, {warnings}, {errors}.',1,NOW(),NOW()),
('monthly_vat_check_cron_key','','text','Monatliche UID-Prüfung: Cron-Schlüssel','Schlüssel für /cron/monthly-vat-check.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key),is_active=1,updated_at=updated_at;
