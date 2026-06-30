-- v267: PDF-Steuerung fuer Pflichtbaustein Firmenkontakt
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('wenzel_company_contact_pdf_title', 'Firmenkontaktdaten Wenzel', 'string', 'PDF-Bausteinname Firmenkontakt', 'Überschrift des Pflichtbausteins Firmenkontakt in der PDF-Ausgabe.', 1, NOW(), NOW()),
('wenzel_company_contact_page_break_mode', 'none', 'string', 'PDF-Seitenumbruch Firmenkontakt', 'Seitenumbruchsteuerung für den Pflichtbaustein Firmenkontakt.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_value = IF(setting_value IS NULL OR setting_value = '', VALUES(setting_value), setting_value),
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
