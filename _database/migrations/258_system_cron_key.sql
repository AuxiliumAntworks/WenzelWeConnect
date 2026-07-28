INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('system_cron_key', '', 'text', 'System-Cron-Schlüssel', 'Gemeinsamer Schlüssel für alle serverseitigen Cronjobs.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
