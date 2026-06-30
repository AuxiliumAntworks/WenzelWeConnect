-- KAL: Überbaustein Logistik-Leistungen
-- Fasst die bestehenden Logistik-Bausteine Destination, Frachtkosten, Laufzeiten und Zusatzleistungen
-- in der PDF-Ausgabe unter einem gemeinsamen Punkt zusammen.

INSERT IGNORE INTO offer_blocks
(category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT
    c.id,
    'logistics.services',
    'Logistik-Leistungen',
    'Überbaustein: bündelt Destination, Frachtkosten, Laufzeiten und Zusatzleistungen in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
    'custom',
    'freight',
    '3',
    'Logistik-Leistungen',
    NULL,
    JSON_OBJECT('editor','logistics_group','loaded_from_block',true),
    JSON_OBJECT('editor','logistics_group','combines', JSON_ARRAY('destination','freight','transit_time','additional_services')),
    0,
    0,
    10,
    1,
    NOW(),
    NOW()
FROM offer_block_categories c
WHERE c.code='freight';

UPDATE offer_blocks
SET
    name='Logistik-Leistungen',
    description='Überbaustein: bündelt Destination, Frachtkosten, Laufzeiten und Zusatzleistungen in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
    group_code='freight',
    default_display_number='3',
    default_title='Logistik-Leistungen',
    default_data_json=JSON_OBJECT('editor','logistics_group','loaded_from_block',true),
    config_json=JSON_OBJECT('editor','logistics_group','combines', JSON_ARRAY('destination','freight','transit_time','additional_services')),
    is_repeatable=0,
    is_active=1,
    updated_at=NOW()
WHERE code='logistics.services';
