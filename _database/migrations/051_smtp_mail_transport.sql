-- v205 / SMTP-Versandweg für KAL-017
-- Ergänzt echte SMTP-Einstellungen für den Angebotsmail-Versand.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_mail_smtp_host', '', 'text', 'SMTP-Host', 'Host des SMTP-Servers, z. B. smtp.office365.com.', 1, NOW(), NOW()),
('offer_mail_smtp_port', '587', 'number', 'SMTP-Port', 'Typisch: 587 für STARTTLS, 465 für SSL.', 1, NOW(), NOW()),
('offer_mail_smtp_encryption', 'tls', 'select', 'SMTP-Verschlüsselung', 'none, tls oder ssl.', 1, NOW(), NOW()),
('offer_mail_smtp_username', '', 'text', 'SMTP-Benutzername', 'Benutzername für SMTP AUTH.', 1, NOW(), NOW()),
('offer_mail_smtp_password', '', 'password', 'SMTP-Passwort', 'Passwort/App-Passwort für SMTP AUTH.', 1, NOW(), NOW()),
('offer_mail_smtp_helo', 'wenzel.auxilium.at', 'text', 'SMTP HELO/EHLO', 'Domain für SMTP HELO/EHLO.', 1, NOW(), NOW()),
('offer_mail_smtp_timeout', '20', 'number', 'SMTP-Timeout', 'Timeout in Sekunden.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=VALUES(is_active),
    updated_at=NOW();

UPDATE offer_settings
SET description='php_mail, smtp, microsoft_graph_delegated oder smtp_oauth.'
WHERE setting_key='offer_mail_transport';
