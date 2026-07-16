-- Schriftgröße der Offert- und Übernahmebedingungen zentral wartbar machen.

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('pdf_font_size_offer_terms', '10', 'number', 'PDF-Schriftgröße Offertbedingungen', 'Schriftgröße für den Baustein Offert- und Übernahmebedingungen in Angebots-PDFs (pt).', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type='number',
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
