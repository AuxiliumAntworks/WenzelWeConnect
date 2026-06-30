-- v1245: Ausschreibungen - mehrere allgemeine Reminder je Ausschreibung
-- Runtime-Schema-Reparatur erfolgt zusätzlich defensiv über wenzel_tender_schema_ensure().

CREATE TABLE IF NOT EXISTS tender_general_reminders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tender_id BIGINT UNSIGNED NOT NULL,
    reminder_kind VARCHAR(40) NOT NULL DEFAULT 'deadline_before',
    title VARCHAR(190) NOT NULL DEFAULT '',
    offset_value INT UNSIGNED NOT NULL DEFAULT 3,
    offset_unit VARCHAR(20) NOT NULL DEFAULT 'days',
    recipient_mode VARCHAR(40) NOT NULL DEFAULT 'processor',
    status_code VARCHAR(30) NOT NULL DEFAULT 'active',
    last_sent_at DATETIME NULL,
    sent_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_tender_general_reminders_tender (tender_id, status_code, reminder_kind),
    INDEX idx_tender_general_reminders_due (status_code, last_sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tender_reminders ADD COLUMN IF NOT EXISTS rule_id BIGINT UNSIGNED NULL;
ALTER TABLE tender_reminders ADD COLUMN IF NOT EXISTS title VARCHAR(190) NULL;
ALTER TABLE tender_reminders ADD COLUMN IF NOT EXISTS scheduled_for DATETIME NULL;
