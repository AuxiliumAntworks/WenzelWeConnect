INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('system_mail_template_enabled', '1', 'boolean', 'Allgemeine Mailvorlage aktiv', 'Formatiert Systemmails automatisch im zentralen HTML-Rahmen.', 1, NOW(), NOW()),
('system_mail_template_logo_url', '', 'text', 'Allgemeine Mailvorlage Logo-URL', 'Öffentlich erreichbare absolute Logo-URL für den Mailkopf.', 1, NOW(), NOW()),
('system_mail_template_logo_height', '64', 'number', 'Allgemeine Mailvorlage Logo-Höhe', 'Logo-Höhe im Mailkopf in Pixel.', 1, NOW(), NOW()),
('system_mail_template_primary', '#82BC21', 'text', 'Allgemeine Mailvorlage Akzentfarbe', 'HEX-Farbe für Badge und Akzente.', 1, NOW(), NOW()),
('system_mail_template_eyebrow', 'WENZEL WeConnect', 'text', 'Allgemeine Mailvorlage Kopfzeile', 'Kurzer Badge-Text im Mailkopf.', 1, NOW(), NOW()),
('system_mail_template_footer', 'Diese Nachricht wurde automatisch über Wenzel WeConnect versendet.', 'textarea', 'Allgemeine Mailvorlage Fußzeile', 'Fußzeile im globalen Mailrahmen.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
