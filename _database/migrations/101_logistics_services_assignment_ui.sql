-- KAL: Logistik-Leistungen als echter, sichtbarer Überbaustein mit Zuordnung vorhandener Angebotsbausteine.
-- Die Inhalte bleiben in den bestehenden Bausteinen; dieser Baustein speichert nur die Auswahl in data_json.logistics_child_ids.

INSERT IGNORE INTO offer_block_categories
(code, name, description, icon, sort_order, is_active, is_required_offer, is_required_pdf, is_validation_relevant, created_at, updated_at)
VALUES
('logistics_services', 'Logistik-Leistungen', 'Überbaustein für Destination, Frachtkosten, Laufzeiten und Zusatzleistungen.', 'world', 32, 1, 0, 0, 1, NOW(), NOW());

INSERT IGNORE INTO offer_block_groups
(code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at)
VALUES
('logistics_services', 'Logistik-Leistungen', 'Container-/Überbaustein für zusammengehörige Logistikleistungen im Angebot.', '3', 320, 1, NOW(), NOW());

INSERT IGNORE INTO offer_blocks
(category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT
    c.id,
    'logistics.services',
    'Logistik-Leistungen',
    'Überbaustein: ordnet bestehende Angebotsbausteine Destination, Frachtkosten, Laufzeiten und Zusatzleistungen einer gemeinsamen PDF-Ausgabe zu.',
    'custom',
    'logistics_services',
    '3',
    'Logistik-Leistungen',
    '',
    JSON_OBJECT('editor','logistics_group','loaded_from_block',true,'logistics_child_ids',JSON_ARRAY()),
    JSON_OBJECT('editor','logistics_group','assignment_mode','existing_offer_blocks','combines', JSON_ARRAY('destination','freight','transit_time','additional_services')),
    0,
    0,
    320,
    1,
    NOW(),
    NOW()
FROM offer_block_categories c
WHERE c.code='logistics_services';

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='logistics_services'
SET
    b.category_id=c.id,
    b.name='Logistik-Leistungen',
    b.description='Überbaustein: ordnet bestehende Angebotsbausteine Destination, Frachtkosten, Laufzeiten und Zusatzleistungen einer gemeinsamen PDF-Ausgabe zu.',
    b.block_type='custom',
    b.group_code='logistics_services',
    b.default_display_number='3',
    b.default_title='Logistik-Leistungen',
    b.default_content='',
    b.default_data_json=JSON_OBJECT('editor','logistics_group','loaded_from_block',true,'logistics_child_ids',JSON_ARRAY()),
    b.config_json=JSON_OBJECT('editor','logistics_group','assignment_mode','existing_offer_blocks','combines', JSON_ARRAY('destination','freight','transit_time','additional_services')),
    b.is_repeatable=0,
    b.is_active=1,
    b.sort_order=320,
    b.updated_at=NOW()
WHERE b.code='logistics.services';
