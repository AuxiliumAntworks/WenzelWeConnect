-- Einmalige Statusmail nach Abschluss oder Abbruch einer Newsletter-Queue.

ALTER TABLE newsletter_campaigns
    ADD COLUMN completion_notification_claimed_at DATETIME NULL AFTER cancelled_by,
    ADD COLUMN completion_notified_at DATETIME NULL AFTER completion_notification_claimed_at,
    ADD COLUMN completion_notification_error TEXT NULL AFTER completion_notified_at,
    ADD KEY idx_newsletter_completion_notification (status,completion_notified_at,completion_notification_claimed_at);

INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES
    ('newsletter_queue_status_recipient_email','weconnect@wenzel-logistics.com','text','Empfänger der Newsletter-Statusmail','Erhält nach Abschluss oder Abbruch einer Newsletter-Queue eine einmalige Zusammenfassung.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label),description=VALUES(description),updated_at=NOW();
