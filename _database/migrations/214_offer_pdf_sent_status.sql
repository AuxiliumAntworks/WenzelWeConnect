-- Nach erfolgreichem Kundenversand setzt "PDF senden" bereits den technischen
-- Angebotsstatus "sent". Die sichtbare Bezeichnung wird einheitlich als
-- "Gesendet" geführt.

INSERT INTO offer_statuses
    (status_key, label, sort_order, is_active, is_final,
     reminder_customer_enabled, reminder_sales_enabled, created_at, updated_at)
VALUES
    ('sent', 'Gesendet', 30, 1, 0, 1, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label='Gesendet',
    is_active=1,
    updated_at=NOW();
