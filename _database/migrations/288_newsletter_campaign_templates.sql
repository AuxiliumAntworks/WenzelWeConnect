-- Wiederverwendbare Newsletter-Kampagnenvorlagen.

CREATE TABLE IF NOT EXISTS newsletter_campaign_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    description VARCHAR(500) NULL,
    design_style ENUM('newsletter_classic','newsletter_compact','info_mail') NOT NULL DEFAULT 'newsletter_classic',
    subject VARCHAR(255) NOT NULL,
    preview_text VARCHAR(255) NULL,
    content_json LONGTEXT NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_campaign_template_name (name),
    KEY idx_newsletter_campaign_template_system (is_system,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO newsletter_campaign_templates (name,description,design_style,subject,preview_text,content_json,is_system,created_at,updated_at) VALUES
    ('Standard-Newsletter','Allgemeine Vorlage für Neuigkeiten und Kundeninformationen.','newsletter_classic','Neuigkeiten von Wenzel Logistics','Aktuelle Informationen von Wenzel Logistics','[{"type":"heading","text":"Neuigkeiten von Wenzel Logistics","url":""},{"type":"text","text":"<p>Guten Tag {vorname} {nachname},</p><p>hier finden Sie unsere aktuellen Informationen.</p>","url":""},{"type":"signature","text":"<p>Freundliche Grüße</p>{signatur}","url":""}]',1,NOW(),NOW()),
    ('Firmenvorstellung','Vorlage für die persönliche Vorstellung von Wenzel Logistics.','info_mail','Unternehmensvorstellung Wenzel Logistics',NULL,'[{"type":"text","text":"<p>{briefanrede},</p><p>gerne möchten wir Ihnen Wenzel Logistics kurz vorstellen.</p><p>Wir unterstützen Unternehmen mit professionellen Logistiklösungen und freuen uns auf ein persönliches Gespräch.</p>","url":""},{"type":"signature","text":"<p>Freundliche Grüße</p>{signatur}","url":""}]',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE is_system=VALUES(is_system);
