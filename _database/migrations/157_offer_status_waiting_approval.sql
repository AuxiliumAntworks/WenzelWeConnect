-- v1335: Angebotsstatus "Warte auf Freigabe" vor "Gesendet"

ALTER TABLE offers
    MODIFY COLUMN status ENUM(
        'draft',
        'calculation',
        'review',
        'approval_pending',
        'sent',
        'accepted',
        'rejected',
        'expired',
        'cancelled',
        'archived'
    ) NOT NULL DEFAULT 'draft';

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

INSERT INTO offer_statuses (
    status_key,label,sort_order,is_active,is_final,
    reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at
) VALUES (
    'approval_pending','Warte auf Freigabe',25,1,0,0,0,NOW(),NOW()
)
ON DUPLICATE KEY UPDATE
    label=VALUES(label),
    sort_order=VALUES(sort_order),
    is_active=1,
    is_final=0,
    reminder_customer_enabled=0,
    reminder_sales_enabled=0,
    updated_at=NOW();
