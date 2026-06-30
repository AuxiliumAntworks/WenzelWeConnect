-- v295: Kontakt und Ansprechpartner fachlich trennen.
-- Kontakt = Wenzel-Firmendaten.
-- Ansprechpartner = alle aktiven Wenzel-Ansprechpartner, gruppiert nach Abteilungen.

UPDATE offer_block_groups
SET name='Kontakt',
    description='Gesperrter Platzhalter für die zentralen Wenzel-Firmendaten.',
    is_active=1,
    is_validation_relevant=1,
    updated_at=NOW()
WHERE code='contact';

UPDATE offer_block_groups
SET name='Ansprechpartner',
    description='Gesperrter Platzhalter für alle aktiven Wenzel-Ansprechpartner, gruppiert nach Abteilungen.',
    is_active=1,
    is_validation_relevant=1,
    updated_at=NOW()
WHERE code='contact_persons';

UPDATE offer_blocks
SET name='Kontakt',
    description='Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den zentral administrierten Wenzel-Firmendaten.',
    block_type='contact',
    group_code='contact',
    default_title='Kontakt',
    default_content='',
    default_data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','company_contact','loaded_from_block',true),
    config_json=JSON_OBJECT('editor','contact_placeholder','locked',true,'source','company_contact','placeholder_source','company_contact'),
    is_required=1,
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='wenzel.contact_placeholder';

UPDATE offer_blocks
SET name='Ansprechpartner',
    description='Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus allen aktiven Wenzel-Ansprechpartnern, gruppiert nach Abteilungen.',
    block_type='contact',
    group_code='contact_persons',
    default_title='Ansprechpartner',
    default_content='',
    default_data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','contact_persons','loaded_from_block',true),
    config_json=JSON_OBJECT('editor','contact_placeholder','locked',true,'source','contact_persons','placeholder_source','contact_persons'),
    is_required=1,
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='wenzel.contact_persons_placeholder';

UPDATE offer_block_instances
SET title='Kontakt',
    data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','company_contact','loaded_from_block',true),
    updated_at=NOW()
WHERE block_code='wenzel.contact_placeholder';

UPDATE offer_block_instances
SET title='Ansprechpartner',
    data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','contact_persons','loaded_from_block',true),
    updated_at=NOW()
WHERE block_code='wenzel.contact_persons_placeholder';
