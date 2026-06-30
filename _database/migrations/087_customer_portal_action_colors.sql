-- v362: Kundenportal-Aktionsfarben nach Ampelprinzip zentral administrierbar
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('customer_portal_color_accept', '#82BC21', 'text', 'Kundenportal: Annehmen-Farbe', 'Buttonfarbe für Angebot annehmen im Kundenportal.', 1, NOW(), NOW()),
('customer_portal_color_change', '#FBBA02', 'text', 'Kundenportal: Änderungs-Farbe', 'Buttonfarbe für Änderungen anfordern im Kundenportal.', 1, NOW(), NOW()),
('customer_portal_color_reject', '#D93025', 'text', 'Kundenportal: Ablehnen-Farbe', 'Buttonfarbe für Angebot ablehnen im Kundenportal.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
