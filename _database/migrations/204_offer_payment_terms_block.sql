-- Zahlungsbedingungen als verpflichtender Unterbaustein der Logistik-Bausteine.
-- Der Inhalt bleibt als Variable gespeichert und wird erst bei der Ausgabe
-- aus Kundenwerten bzw. den zentralen Standardwerten aufgelöst.

INSERT INTO offer_structure_rules
    (area_key, label, parent_key, sort_order, numbering_enabled, is_superblock, is_active, created_at, updated_at)
VALUES
    ('logistics_payment_terms', 'Zahlungsbedingungen', 'logistics_container', 180, 1, 0, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    label=VALUES(label),
    parent_key=VALUES(parent_key),
    sort_order=VALUES(sort_order),
    numbering_enabled=1,
    is_superblock=0,
    is_active=1,
    updated_at=NOW();

INSERT IGNORE INTO offer_blocks
    (category_id, code, name, description, block_type, group_code, sector_code,
     structure_area_key, default_display_number, default_title, default_content,
     default_data_json, config_json, is_required, is_repeatable, sort_order,
     is_active, created_at, updated_at)
SELECT
    c.id,
    'logistics.payment_terms',
    'Zahlungsbedingungen',
    'Übernimmt Zahlungsbedingungen und Fakturenlauf aus dem Kundenstamm oder aus den zentralen Standardwerten. Bei Tagespreis-Angeboten entfällt der Fakturenlauf.',
    'terms',
    'logistics_services',
    'general',
    'logistics_payment_terms',
    NULL,
    'Zahlungsbedingungen',
    '{{offer.payment_terms_content}}',
    JSON_OBJECT('editor','free_text','system_content','customer_payment_terms','content_mode','variables','default_edit_status','complete','loaded_from_block',true),
    JSON_OBJECT('editor','free_text','system_content','customer_payment_terms'),
    1,
    0,
    380,
    1,
    NOW(),
    NOW()
FROM offer_block_categories c
WHERE c.code='logistics_services';

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='logistics_services'
SET b.category_id=c.id,
    b.name='Zahlungsbedingungen',
    b.description='Übernimmt Zahlungsbedingungen und Fakturenlauf aus dem Kundenstamm oder aus den zentralen Standardwerten. Bei Tagespreis-Angeboten entfällt der Fakturenlauf.',
    b.block_type='terms',
    b.group_code='logistics_services',
    b.sector_code='general',
    b.structure_area_key='logistics_payment_terms',
    b.default_title='Zahlungsbedingungen',
    b.default_content='{{offer.payment_terms_content}}',
    b.default_data_json=JSON_OBJECT('editor','free_text','system_content','customer_payment_terms','content_mode','variables','default_edit_status','complete','loaded_from_block',true),
    b.config_json=JSON_OBJECT('editor','free_text','system_content','customer_payment_terms'),
    b.is_required=1,
    b.is_repeatable=0,
    b.sort_order=380,
    b.is_active=1,
    b.updated_at=NOW()
WHERE b.code='logistics.payment_terms';

-- Bereits erzeugte Angebotsbausteine von festen Momentaufnahmen auf die
-- dynamische Inhaltsvariable umstellen.
UPDATE offer_block_instances obi
JOIN offer_blocks b ON b.id=obi.block_id
SET obi.content='{{offer.payment_terms_content}}',
    obi.data_json=JSON_SET(
        JSON_REMOVE(
            CASE WHEN JSON_VALID(obi.data_json) THEN obi.data_json ELSE JSON_OBJECT() END,
            '$.content', '$.payment_terms_text', '$.invoice_cycle_text',
            '$.payment_terms_source', '$.invoice_cycle_source', '$.daily_price'
        ),
        '$.editor', 'free_text',
        '$.system_content', 'customer_payment_terms',
        '$.content_mode', 'variables',
        '$.default_edit_status', 'complete',
        '$.loaded_from_block', TRUE
    ),
    obi.edit_status='complete',
    obi.updated_at=NOW()
WHERE b.code='logistics.payment_terms';

-- Der Überbaustein ist erforderlich, damit Zahlungsbedingungen immer als
-- Logistik-Unterbaustein und nicht als freistehender Hauptpunkt erscheinen.
UPDATE offer_blocks
SET is_required=1, is_repeatable=0, is_active=1, updated_at=NOW()
WHERE code='logistics.services';

-- Bestehende Vorlagen nachziehen. Neue bzw. bearbeitete Vorlagen werden
-- zusätzlich serverseitig auf beide Pflichtbausteine ergänzt.
INSERT IGNORE INTO offer_block_template_items
    (template_id, block_id, sort_order, created_at, updated_at)
SELECT t.id, b.id,
       CASE b.code WHEN 'logistics.services' THEN 100 ELSE 180 END,
       NOW(), NOW()
FROM offer_block_template_sets t
JOIN offer_blocks b ON b.code IN ('logistics.services','logistics.payment_terms')
WHERE t.is_active=1;
