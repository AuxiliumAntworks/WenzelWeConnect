-- v473: Allgemeine Kontaktadresse fuer Auftragsbuchungen je Abteilung/Bereich.
-- Wartung in Einstellungen -> Ansprechpartner, Ausgabe ueber gesperrten Kontakt-Baustein.

INSERT IGNORE INTO offer_block_groups (
    code, name, description, default_number_prefix, sort_order,
    is_active, is_required_offer, is_required_pdf, is_validation_relevant,
    created_at, updated_at
) VALUES (
    'booking_contact',
    'Auftragsbuchung Kontakt',
    'Allgemeine Telefon- und Mailadresse fuer Auftragsbuchungen je Abteilung/Bereich.',
    '',
    275,
    1, 0, 0, 0,
    NOW(), NOW()
);

UPDATE offer_block_groups
SET name='Auftragsbuchung Kontakt',
    description='Allgemeine Telefon- und Mailadresse fuer Auftragsbuchungen je Abteilung/Bereich.',
    is_active=1,
    updated_at=NOW()
WHERE code='booking_contact';

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES ('wenzel_booking_contacts_json', '[]', 'json', 'Allgemeine Buchungskontakte', 'Telefon und E-Mail fuer Auftragsbuchungen je Abteilung/Bereich.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW();

INSERT IGNORE INTO offer_blocks (
    category_id, code, name, description, block_type, group_code, default_display_number,
    default_title, default_content, default_data_json, config_json,
    is_required, is_repeatable, sort_order, is_active, created_at, updated_at
)
SELECT
    COALESCE((SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1), (SELECT MIN(id) FROM offer_block_categories)),
    'wenzel.booking_contact_placeholder',
    'Auftragsbuchung Kontakt',
    'Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den allgemeinen Buchungskontakten je Abteilung/Bereich.',
    'contact',
    'booking_contact',
    '',
    'Auftragsbuchung Kontakt',
    '',
    JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','booking_contact','loaded_from_block',true),
    JSON_OBJECT('editor','contact_placeholder','locked',true,'source','booking_contact','placeholder_source','booking_contact'),
    0,
    0,
    275,
    1,
    NOW(),
    NOW()
FROM DUAL
WHERE EXISTS (SELECT 1 FROM offer_block_categories LIMIT 1);

UPDATE offer_blocks
SET name='Auftragsbuchung Kontakt',
    description='Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den allgemeinen Buchungskontakten je Abteilung/Bereich.',
    block_type='contact',
    group_code='booking_contact',
    default_title='Auftragsbuchung Kontakt',
    default_content='',
    default_data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','booking_contact','loaded_from_block',true),
    config_json=JSON_OBJECT('editor','contact_placeholder','locked',true,'source','booking_contact','placeholder_source','booking_contact'),
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='wenzel.booking_contact_placeholder';
