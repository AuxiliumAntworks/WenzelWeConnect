-- v514: Allgemeine E-Mail-Signatur für alle Systemmails
-- Idempotent.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('offer_mail_signature_enabled', '1', 'boolean', 'Allgemeine E-Mail-Signatur aktiv', 'Hängt die globale Signatur an alle Systemmails an.', 1, NOW(), NOW()),
('offer_mail_signature_text', 'Wenzel Logistics GmbH\nCargo Center Graz\nWerndorf 100\n8402 Werndorf\n\nwww.wenzel-logistics.com', 'html', 'Allgemeine E-Mail-Signatur Text', 'Wartbarer Signaturtext für alle Mails.', 1, NOW(), NOW()),
('offer_mail_signature_logo_url', '', 'text', 'Allgemeine E-Mail-Signatur Logo-URL', 'Öffentlich erreichbare absolute URL zum Signaturlogo.', 1, NOW(), NOW()),
('offer_mail_signature_logo_height', '52', 'number', 'Allgemeine E-Mail-Signatur Logohöhe', 'Logohöhe in Pixel.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
