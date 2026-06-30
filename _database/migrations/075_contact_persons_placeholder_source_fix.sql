-- v296: Kontakt- und Ansprechpartner-Platzhalter endgültig fachlich trennen.
-- Kontakt = Wenzel-Firmendaten. Ansprechpartner = alle Ansprechpartner nach Abteilungen.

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

UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id=obi.block_id
SET obi.block_code='wenzel.contact_placeholder',
    obi.group_code='contact',
    obi.title='Kontakt',
    obi.data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','company_contact','loaded_from_block',true),
    obi.updated_at=NOW()
WHERE ob.code='wenzel.contact_placeholder';

UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id=obi.block_id
SET obi.block_code='wenzel.contact_persons_placeholder',
    obi.group_code='contact_persons',
    obi.title='Ansprechpartner',
    obi.data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','contact_persons','loaded_from_block',true),
    obi.updated_at=NOW()
WHERE ob.code='wenzel.contact_persons_placeholder';

-- Reparatur für bereits falsch angelegte Instanzen, die zwar Ansprechpartner heißen,
-- aber noch mit altem Kontakt-Code/Datenbestand gespeichert wurden.
UPDATE offer_block_instances
SET block_code='wenzel.contact_persons_placeholder',
    group_code='contact_persons',
    data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','contact_persons','loaded_from_block',true),
    updated_at=NOW()
WHERE LOWER(TRIM(title))='ansprechpartner';
