INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('pdf_destination_pickup_icon', 'upload', 'text', 'PDF-Destinationen Icon Abholung', 'UIKIT-Icon fuer ausgehende/Abhol-Destinationen im Angebots-PDF.', 1, NOW(), NOW()),
('pdf_destination_delivery_icon', 'download', 'text', 'PDF-Destinationen Icon Lieferung', 'UIKIT-Icon fuer eintreffende/Liefer-Destinationen im Angebots-PDF.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
setting_type=VALUES(setting_type),
label=VALUES(label),
description=VALUES(description),
is_active=1,
updated_at=NOW();
