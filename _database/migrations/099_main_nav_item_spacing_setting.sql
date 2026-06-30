INSERT INTO design_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('main_nav_item_spacing', '9', 'number', 'Abstand Hauptmenüpunkte', 'Horizontaler Innenabstand links und rechts je Hauptmenüpunkt in Pixel', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
