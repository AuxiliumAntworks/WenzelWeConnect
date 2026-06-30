-- v291: Ansprechpartner als eigener gesperrter Platzhalterbaustein.
-- Ziel: Kontakt und Ansprechpartner sind getrennte Bausteinarten und ihre Reihenfolge
-- wird über Einstellungen -> Bausteinarten gesteuert.

INSERT IGNORE INTO offer_block_groups (
    code, name, description, default_number_prefix, sort_order,
    is_active, is_required_offer, is_required_pdf, is_validation_relevant,
    created_at, updated_at
) VALUES (
    'contact_persons',
    'Ansprechpartner',
    'Gesperrter Platzhalter für die im Angebot zugeordneten Wenzel-Ansprechpartner.',
    '',
    270,
    1, 1, 1, 1,
    NOW(), NOW()
);

UPDATE offer_block_groups
SET name='Ansprechpartner',
    description='Gesperrter Platzhalter für die im Angebot zugeordneten Wenzel-Ansprechpartner.',
    is_active=1,
    is_required_offer=1,
    is_required_pdf=1,
    is_validation_relevant=1,
    updated_at=NOW()
WHERE code='contact_persons';

-- Kontakt bleibt eigene Bausteinart; die Position ist ab jetzt in den Bausteinarten steuerbar.
UPDATE offer_block_groups
SET is_active=1,
    is_validation_relevant=1,
    updated_at=NOW()
WHERE code='contact';

INSERT IGNORE INTO offer_blocks (
    category_id, code, name, description, block_type, group_code, default_display_number,
    default_title, default_content, default_data_json, config_json,
    is_required, is_repeatable, sort_order, is_active, created_at, updated_at
)
SELECT
    COALESCE((SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1), (SELECT MIN(id) FROM offer_block_categories)),
    'wenzel.contact_persons_placeholder',
    'Ansprechpartner',
    'Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den im Angebot zugeordneten Wenzel-Ansprechpartnern.',
    'contact',
    'contact_persons',
    '',
    'Ansprechpartner',
    '',
    JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','offer_contacts','loaded_from_block',true),
    JSON_OBJECT('editor','contact_placeholder','locked',true,'source','offer_contacts','placeholder_source','offer_contacts'),
    1,
    0,
    270,
    1,
    NOW(),
    NOW()
FROM DUAL
WHERE EXISTS (SELECT 1 FROM offer_block_categories LIMIT 1);

UPDATE offer_blocks
SET name='Ansprechpartner',
    description='Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den im Angebot zugeordneten Wenzel-Ansprechpartnern.',
    block_type='contact',
    group_code='contact_persons',
    default_title='Ansprechpartner',
    default_content='',
    default_data_json=JSON_OBJECT('editor','contact_placeholder','is_locked',true,'placeholder_source','offer_contacts','loaded_from_block',true),
    config_json=JSON_OBJECT('editor','contact_placeholder','locked',true,'source','offer_contacts','placeholder_source','offer_contacts'),
    is_required=1,
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='wenzel.contact_persons_placeholder';
