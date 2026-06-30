-- PDF-Fußzeile für Angebotsdokumente
-- Links: Angebotsnummer / Kundenname / Datum, rechts: Seite x von y

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('pdf_footer_enabled', '1', 'boolean', 'PDF-Fußzeile aktiv', 'Aktiviert die Fußzeile in Angebots-PDFs.', 1, NOW(), NOW()),
('pdf_footer_left_template', '{{offer_number}} / {{customer_name}} / {{offer_date}}', 'text', 'PDF-Fußzeile links', 'Platzhalter: {{offer_number}}, {{customer_name}}, {{offer_date}}', 1, NOW(), NOW()),
('pdf_footer_accent_color', '#82BC21', 'color', 'PDF-Fußzeile Akzentfarbe', 'Akzentlinie der Angebots-PDF-Fußzeile.', 1, NOW(), NOW()),
('pdf_footer_dark_color', '#111429', 'color', 'PDF-Fußzeile Hintergrund', 'Dunkler Badge-Hintergrund der linken PDF-Fußzeile.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_value = VALUES(setting_value),
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = VALUES(is_active),
    updated_at = NOW();
