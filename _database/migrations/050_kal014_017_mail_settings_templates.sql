-- v204 / KAL-014 + KAL-017: zentrale Maileinstellungen, Angebotsmail-Vorlage, Archiv-BCC, Microsoft-365-Vorbereitung
-- Idempotent: kann mehrfach ausgeführt werden.

INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.mail_settings', 'Maileinstellungen verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('offers.mail','offers.mail_settings');

CREATE TABLE IF NOT EXISTS offer_mail_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    sent_by INT UNSIGNED NULL,
    to_email VARCHAR(255) NOT NULL,
    cc_email VARCHAR(500) NULL,
    bcc_email VARCHAR(500) NULL,
    reply_to_email VARCHAR(255) NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NULL,
    attachment_filename VARCHAR(255) NULL,
    status ENUM('sent','failed') NOT NULL DEFAULT 'sent',
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_offer_mail_log_offer (offer_id),
    INDEX idx_offer_mail_log_created (created_at),
    CONSTRAINT fk_offer_mail_log_offer_v204 FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_mail_transport', 'php_mail', 'select', 'Mailversand-Art', 'php_mail, microsoft_graph_delegated oder smtp_oauth. Microsoft Graph ist strukturell vorbereitet.', 1, NOW(), NOW()),
('offer_mail_from_email', 'angebote@wenzel-logistics.com', 'email', 'Technische Absenderadresse', 'Absenderadresse bei PHP-Mail/Systemmail-Versand.', 1, NOW(), NOW()),
('offer_mail_from_name', 'Wenzel Logistics', 'text', 'Absendername', 'Absendername für Angebotsmails.', 1, NOW(), NOW()),
('offer_mail_reply_to_mode', 'user', 'select', 'Reply-To-Vorbelegung', 'user, fixed oder empty.', 1, NOW(), NOW()),
('offer_mail_reply_to_email', '', 'email', 'Fixe Reply-To-Adresse', 'Wird verwendet, wenn Reply-To-Modus fixed ist.', 1, NOW(), NOW()),
('offer_mail_archive_bcc', '', 'email', 'Archiv-BCC-Adresse', 'Jede Angebotsmail wird automatisch zusätzlich per BCC an diese Adresse gesendet.', 1, NOW(), NOW()),
('offer_mail_user_copy_enabled', '1', 'boolean', 'User-Kopie aktiv', 'Der versendende User erhält die Kundenmail separat mit Betreffpräfix Kundenmail: .', 1, NOW(), NOW()),
('offer_mail_user_copy_subject_prefix', 'Kundenmail: ', 'text', 'Betreffpräfix User-Kopie', 'Präfix für die separate Kopie an den versendenden User.', 1, NOW(), NOW()),
('offer_mail_default_subject', 'Ihr Angebot {offer.number}', 'text', 'Standard-Betreff Angebotsmail', 'Variablen: {offer.number}, {offer.title}, {customer.name}, {user.name}', 1, NOW(), NOW()),
('offer_mail_default_body', 'Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\n{user.name}', 'textarea', 'Standard-Text Angebotsmail', 'Variablen: {offer.number}, {offer.title}, {customer.name}, {user.name}, {user.email}', 1, NOW(), NOW()),
('offer_mail_m365_client_id', '', 'text', 'Microsoft 365 Client ID', 'Für spätere Graph-OAuth-Verbindung.', 1, NOW(), NOW()),
('offer_mail_m365_tenant_hint', 'common', 'text', 'Microsoft 365 Tenant-Hinweis', 'z. B. common oder Tenant-ID. Aktivierung erfolgt später per Login-Fenster.', 1, NOW(), NOW()),
('offer_mail_m365_connected_email', '', 'email', 'Verbundenes Microsoft-Konto', 'Wird nach OAuth-Verbindung befüllt.', 1, NOW(), NOW()),
('offer_mail_test_mode', '0', 'boolean', 'Mail-Testmodus', 'Wenn aktiv, kann der Versand technisch geprüft werden; produktiver Kundenversand sollte gesondert kontrolliert werden.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=VALUES(is_active),
    updated_at=NOW();
