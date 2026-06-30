-- v474: Gesamtkontaktbaustein
-- Fasst Unternehmen, Ansprechpartner und Auftragskontakt im Angebot/PDF als x.1, x.2, x.3 zusammen.

INSERT IGNORE INTO offer_block_groups (
    code, name, description, default_number_prefix, sort_order,
    is_active, is_required_offer, is_required_pdf, is_validation_relevant,
    created_at, updated_at
) VALUES (
    'contact_group',
    'Kontakt',
    'Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.',
    '',
    260,
    1, 0, 0, 0,
    NOW(), NOW()
);

UPDATE offer_block_groups
SET name='Kontakt',
    description='Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.',
    is_active=1,
    updated_at=NOW()
WHERE code='contact_group';

INSERT IGNORE INTO offer_blocks (
    category_id, code, name, description, block_type, group_code, default_display_number,
    default_title, default_content, default_data_json, config_json,
    is_required, is_repeatable, sort_order, is_active, created_at, updated_at
)
SELECT
    COALESCE((SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1), (SELECT MIN(id) FROM offer_block_categories)),
    'wenzel.contact_group',
    'Kontakt',
    'Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
    'custom',
    'contact_group',
    '18',
    'Kontakt',
    '',
    JSON_OBJECT('editor','contact_group','loaded_from_block',true,'contact_child_ids',JSON_ARRAY(),'contact_child_ids_touched',false),
    JSON_OBJECT('editor','contact_group','combines',JSON_ARRAY('company_contact','contact_persons','booking_contact')),
    0,
    0,
    260,
    1,
    NOW(),
    NOW()
FROM DUAL
WHERE EXISTS (SELECT 1 FROM offer_block_categories LIMIT 1);

UPDATE offer_blocks
SET name='Kontakt',
    description='Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
    block_type='custom',
    group_code='contact_group',
    default_display_number='18',
    default_title='Kontakt',
    default_content='',
    default_data_json=JSON_OBJECT('editor','contact_group','loaded_from_block',true,'contact_child_ids',JSON_ARRAY(),'contact_child_ids_touched',false),
    config_json=JSON_OBJECT('editor','contact_group','combines',JSON_ARRAY('company_contact','contact_persons','booking_contact')),
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='wenzel.contact_group';
