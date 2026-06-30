-- Stellt sicher, dass die PDF-Fußzeilen-Schriftgröße in offer_settings vorhanden ist.
-- Bestehende Werte bleiben erhalten.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('pdf_font_size_footer', '7.5', 'number', 'PDF-Fußzeile Schriftgröße', 'Schriftgröße der Angebots-PDF-Fußzeile in pt.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = VALUES(is_active),
    updated_at = NOW();
