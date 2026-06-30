INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('customer_portal_footer_label', 'Wenzel Logistics', 'text', 'Kundenportal: Footer-Bezeichnung', 'Bezeichnung in der Fußzeile des Kundenportals.', 1, NOW(), NOW()),
('customer_portal_footer_text', '', 'textarea', 'Kundenportal: Footer-Text', 'Optionaler Hinweistext in der Fußzeile des Kundenportals.', 1, NOW(), NOW()),
('customer_portal_footer_website_label', 'Webseite', 'text', 'Kundenportal: Website-Linktext', 'Linktext für die Website in der Kundenportal-Fußzeile.', 1, NOW(), NOW()),
('customer_portal_footer_website_url', 'https://www.wenzel-logistics.com', 'url', 'Kundenportal: Website-URL', 'URL zur Website in der Kundenportal-Fußzeile.', 1, NOW(), NOW()),
('customer_portal_footer_imprint_label', 'Impressum', 'text', 'Kundenportal: Impressum-Linktext', 'Linktext für das Impressum in der Kundenportal-Fußzeile.', 1, NOW(), NOW()),
('customer_portal_footer_imprint_url', '', 'url', 'Kundenportal: Impressum-URL', 'URL zum Impressum in der Kundenportal-Fußzeile.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
setting_value = VALUES(setting_value),
setting_type = VALUES(setting_type),
label = VALUES(label),
description = VALUES(description),
is_active = 1,
updated_at = NOW();
