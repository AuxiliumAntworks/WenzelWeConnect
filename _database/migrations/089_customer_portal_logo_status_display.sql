-- v365: Kundenportal Logogröße und deutsche Statusdarstellung
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('customer_portal_logo_height', '52', 'number', 'Kundenportal: Logogröße', 'Höhe des Logos auf der öffentlichen Kundenportal-/Angebotsseite in Pixel.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE updated_at=NOW();
