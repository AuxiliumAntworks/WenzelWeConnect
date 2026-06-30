-- Administrierbare Schriftgröße für verkleinerten Beschreibungstext in Angebots-PDFs.
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES ('pdf_font_size_description', '9', 'number', 'PDF-Beschreibungstext verkleinert', 'Schriftgröße für verkleinerten Beschreibungstext in Angebots-PDFs, z. B. bei Zusatzleistungen.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    updated_at = NOW();
