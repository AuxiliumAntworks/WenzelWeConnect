-- Zustellung von Verbesserungsvorschlägen an die aktiven Sysadmins protokollieren.

ALTER TABLE improvement_suggestions
    ADD COLUMN notification_recipients VARCHAR(2000) NULL AFTER status,
    ADD COLUMN notification_sent_at DATETIME NULL AFTER notification_recipients,
    ADD COLUMN notification_error TEXT NULL AFTER notification_sent_at;

