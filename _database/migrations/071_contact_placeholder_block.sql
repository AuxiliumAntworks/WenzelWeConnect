-- v284: Kontakt-Baustein als gesperrten Platzhalter führen.
-- Der Inhalt wird nicht als Freitext gepflegt, sondern aus Angebots-/Wenzel-Kontaktdaten erzeugt.

INSERT IGNORE INTO offer_block_groups (code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at)
VALUES ('contact', 'Kontakt', 'Gesperrter Platzhalter für Wenzel-Ansprechpartner im Angebot.', '2', 260, 1, NOW(), NOW());

UPDATE offer_block_groups
SET is_validation_relevant=1, updated_at=NOW()
WHERE code IN ('contact','company_contact');

INSERT IGNORE INTO offer_blocks (
    category_id, code, name, description, block_type, group_code, default_display_number,
    default_title, default_content, default_data_json, config_json,
    is_required, is_repeatable, sort_order, is_active, created_at, updated_at
)
SELECT c.id,
       'wenzel.contact_placeholder',
       'Kontakt',
       'Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den im Angebot zugeordneten Wenzel-Ansprechpartnern.',
       'contact',
       'contact',
       '2.9',
       'Kontakt',
       '',
       JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','offer_contacts','loaded_from_block',true),
       JSON_OBJECT('editor','contact_placeholder','locked',true,'source','offer_contacts'),
       0,
       0,
       260,
       1,
       NOW(),
       NOW()
FROM offer_block_categories c
WHERE c.code='terms'
LIMIT 1;

UPDATE offer_blocks
SET block_type='contact',
    config_json=JSON_OBJECT('editor','contact_placeholder','locked',true,'source','offer_contacts'),
    default_data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','offer_contacts','loaded_from_block',true),
    default_content='',
    is_repeatable=0,
    updated_at=NOW()
WHERE block_type='contact'
   OR group_code IN ('contact','company_contact','wenzel_contact')
   OR code IN ('contact','kontakt','wenzel.contact','wenzel_contact','company.contact','company_contact','wenzel.company_contact','wenzel.contact_placeholder')
   OR code LIKE '%contact%'
   OR code LIKE '%kontakt%'
   OR name LIKE '%Kontakt%';
