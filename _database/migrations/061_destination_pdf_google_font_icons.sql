INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('pdf_destination_pickup_icon', 'logout', 'text', 'PDF-Destinationen Google-Font-Icon Abholung', 'Google Fonts / Material Symbols Icon-Name fuer ausgehende/Abhol-Destinationen im Angebots-PDF.', 1, NOW(), NOW()),
('pdf_destination_delivery_icon', 'login', 'text', 'PDF-Destinationen Google-Font-Icon Lieferung', 'Google Fonts / Material Symbols Icon-Name fuer eintreffende/Liefer-Destinationen im Angebots-PDF.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    setting_type = VALUES(setting_type),
    is_active = 1,
    updated_at = NOW();
