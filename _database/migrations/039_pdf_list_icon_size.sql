-- Größe des globalen Icons für ungeordnete Aufzählungen in Angebots-PDFs.
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES ('pdf_list_icon_size_mm', '3.2', 'number', 'PDF-Icongröße Aufzählungen', 'Größe des in den Design-Einstellungen geladenen Icons für PDF-Aufzählungen in Millimeter.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    updated_at = NOW();
