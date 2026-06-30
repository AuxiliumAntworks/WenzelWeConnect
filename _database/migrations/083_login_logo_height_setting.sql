INSERT INTO design_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES ('login_logo_height', '92', 'number', 'Login-Logohöhe', 'Höhe des Logos auf der Login-Seite in Pixel', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
