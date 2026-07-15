-- Zentral wartbare Vorbelegungen für Zahlungsbedingungen neuer Unternehmen.

INSERT IGNORE INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('customer_default_payment_terms_days', '30', 'number', 'Standard-Zahlungsziel in Tagen', 'Vorbelegung des Netto-Zahlungsziels bei neuen Unternehmen.', 1, NOW(), NOW()),
    ('customer_default_invoice_cycle_days', '30', 'number', 'Standard-Fakturenlauf in Tagen', 'Vorbelegung des Fakturenlaufs bei neuen Unternehmen.', 1, NOW(), NOW());
