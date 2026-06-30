-- v458: Wartbare Angebotsstati inkl. Reminder-Freigaben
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
('draft','Entwurf',10,1,0,0,0,NOW(),NOW()),
('created','Angelegt',20,1,0,0,0,NOW(),NOW()),
('sent','Versendet',30,1,0,1,1,NOW(),NOW()),
('delivered','Zugestellt',40,1,0,1,1,NOW(),NOW()),
('downloaded','Heruntergeladen',50,1,0,1,1,NOW(),NOW()),
('viewed','Gesehen',60,1,0,1,1,NOW(),NOW()),
('change_requested','Änderung angefordert',70,1,0,0,1,NOW(),NOW()),
('accepted','Angenommen',80,1,1,0,0,NOW(),NOW()),
('rejected','Abgelehnt',90,1,1,0,0,NOW(),NOW()),
('expired','Abgelaufen',100,1,1,0,0,NOW(),NOW()),
('cancelled','Storniert',110,1,1,0,0,NOW(),NOW()),
('archived','Archiviert',120,1,1,0,0,NOW(),NOW())
ON DUPLICATE KEY UPDATE
    label=VALUES(label),
    sort_order=VALUES(sort_order),
    is_active=VALUES(is_active),
    is_final=VALUES(is_final),
    reminder_customer_enabled=VALUES(reminder_customer_enabled),
    reminder_sales_enabled=VALUES(reminder_sales_enabled),
    updated_at=NOW();
