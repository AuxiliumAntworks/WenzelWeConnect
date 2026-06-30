-- v459: Status-Matching fuer Reminder robuster machen
-- Hinweis: Bestehende Admin-Einstellungen in offer_statuses werden NICHT überschrieben.
CREATE TABLE IF NOT EXISTS offer_statuses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    status_key VARCHAR(80) NOT NULL UNIQUE,
    label VARCHAR(160) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_final TINYINT(1) NOT NULL DEFAULT 0,
    reminder_customer_enabled TINYINT(1) NOT NULL DEFAULT 0,
    reminder_sales_enabled TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES
('sent','Versendet',30,1,0,1,1,NOW(),NOW()),
('delivered','Zugestellt',40,1,0,1,1,NOW(),NOW()),
('downloaded','Heruntergeladen',50,1,0,1,1,NOW(),NOW()),
('viewed','Gesehen',60,1,0,1,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE updated_at=updated_at;
