-- Eigene Icongröße für Aufzählungen in den Offert- und Lieferbedingungen.

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('pdf_terms_list_icon_size_mm', '3.2', 'number', 'Icongröße Offert- und Lieferbedingungen', 'Icongröße für Aufzählungen im Baustein Offert- und Lieferbedingungen in Millimeter.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type='number',
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
