-- Newsletter-Zielgruppen, Kampagnen, Versandprotokoll und globale Abmeldungen.

CREATE TABLE IF NOT EXISTS newsletter_recipient_lists (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    source_type ENUM('customers','excel') NOT NULL,
    filter_json LONGTEXT NULL,
    source_filename VARCHAR(255) NULL,
    recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_newsletter_lists_created (created_at),
    KEY idx_newsletter_lists_source (source_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_recipients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    list_id BIGINT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    customer_contact_id INT UNSIGNED NULL,
    email VARCHAR(320) NOT NULL,
    first_name VARCHAR(120) NULL,
    last_name VARCHAR(120) NULL,
    company_name VARCHAR(255) NULL,
    country_code VARCHAR(8) NULL,
    language_code VARCHAR(8) NULL,
    department VARCHAR(150) NULL,
    source ENUM('customer_contact','customer','excel') NOT NULL,
    status ENUM('active','suppressed','invalid') NOT NULL DEFAULT 'active',
    unsubscribe_token CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_recipient_email (list_id, email),
    UNIQUE KEY uq_newsletter_recipient_token (unsubscribe_token),
    KEY idx_newsletter_recipients_status (list_id, status),
    KEY idx_newsletter_recipients_customer (customer_id),
    CONSTRAINT fk_newsletter_recipient_list FOREIGN KEY (list_id) REFERENCES newsletter_recipient_lists(id) ON DELETE CASCADE,
    CONSTRAINT fk_newsletter_recipient_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_recipient_contact FOREIGN KEY (customer_contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_campaigns (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(190) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    preview_text VARCHAR(255) NULL,
    list_id BIGINT UNSIGNED NULL,
    recipient_mode ENUM('list','direct','system') NOT NULL DEFAULT 'list',
    design_style ENUM('newsletter_classic','newsletter_compact','info_mail') NOT NULL DEFAULT 'newsletter_classic',
    direct_recipients_json LONGTEXT NULL,
    content_json LONGTEXT NOT NULL,
    sender_name VARCHAR(190) NULL,
    reply_to VARCHAR(320) NULL,
    status ENUM('draft','queued','sending','sent','failed') NOT NULL DEFAULT 'draft',
    recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
    sent_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    queued_at DATETIME NULL,
    sent_at DATETIME NULL,
    KEY idx_newsletter_campaign_status (status, created_at),
    KEY idx_newsletter_campaign_list (list_id),
    CONSTRAINT fk_newsletter_campaign_list FOREIGN KEY (list_id) REFERENCES newsletter_recipient_lists(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id BIGINT UNSIGNED NOT NULL,
    recipient_id BIGINT UNSIGNED NULL,
    email VARCHAR(320) NOT NULL,
    first_name VARCHAR(120) NULL,
    last_name VARCHAR(120) NULL,
    company_name VARCHAR(255) NULL,
    unsubscribe_token CHAR(64) NULL,
    status ENUM('pending','sending','sent','failed','suppressed') NOT NULL DEFAULT 'pending',
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_delivery_email (campaign_id, email),
    UNIQUE KEY uq_newsletter_delivery_unsubscribe (unsubscribe_token),
    KEY idx_newsletter_delivery_queue (campaign_id, status, id),
    CONSTRAINT fk_newsletter_delivery_campaign FOREIGN KEY (campaign_id) REFERENCES newsletter_campaigns(id) ON DELETE CASCADE,
    CONSTRAINT fk_newsletter_delivery_recipient FOREIGN KEY (recipient_id) REFERENCES newsletter_recipients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_campaign_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(700) NOT NULL,
    mime_type VARCHAR(190) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_newsletter_attachment_campaign (campaign_id,id),
    CONSTRAINT fk_newsletter_attachment_campaign FOREIGN KEY (campaign_id) REFERENCES newsletter_campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_suppressions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(320) NOT NULL,
    reason ENUM('unsubscribe','manual','bounce','complaint') NOT NULL DEFAULT 'unsubscribe',
    source_campaign_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_suppression_email (email),
    KEY idx_newsletter_suppression_created (created_at),
    CONSTRAINT fk_newsletter_suppression_campaign FOREIGN KEY (source_campaign_id) REFERENCES newsletter_campaigns(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code,name,description,category,created_at,updated_at) VALUES
    ('newsletters.manage', 'Newsletter verwalten', 'Empfängerlisten erstellen, Newsletter gestalten und versenden.', 'communication', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),category=VALUES(category),updated_at=NOW();

-- Zum Start ausschließlich Superadmins und die übergeordnete Sysadmin-Rolle.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code='newsletters.manage'
WHERE LOWER(r.code) IN ('superadmin','sysadmin');

INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES
    ('newsletter_send_limit_per_hour','100','number','Newsletter-Mails pro Stunde','Globales Versandlimit innerhalb eines rollierenden 60-Minuten-Fensters.',1,NOW(),NOW()),
    ('newsletter_send_batch_size','10','number','Newsletter-Batchgröße','Maximale Anzahl E-Mails pro Queue-Lauf.',1,NOW(),NOW()),
    ('newsletter_show_logo','1','bool','Logo im Newsletter-Header','Zeigt das zentral gepflegte Logo im Newsletter-Header.',1,NOW(),NOW()),
    ('newsletter_header_title','Wenzel Logistics','text','Newsletter-Header Titel','Grundtitel für klassische und kompakte Newsletter.',1,NOW(),NOW()),
    ('newsletter_header_text','','text','Newsletter-Header Zusatztext','Optionaler Zusatztext im Newsletter-Header.',1,NOW(),NOW()),
    ('newsletter_footer_text','Wenzel Logistics · Transport und Logistik','text','Newsletter-Footer','Text oberhalb des technisch verpflichtenden Abmeldelinks.',1,NOW(),NOW()),
    ('newsletter_info_header_text','','text','Info-Mail Header','Optionaler schlichter Kopftext für Info-Mails.',1,NOW(),NOW()),
    ('newsletter_info_footer_text','Freundliche Grüße\nWenzel Logistics','text','Info-Mail Footer','Schlichter Abschluss einer regulären Info-Mail ohne Abmeldung.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label),description=VALUES(description),updated_at=NOW();
