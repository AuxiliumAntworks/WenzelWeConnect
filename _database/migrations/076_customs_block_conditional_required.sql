-- v302: Neuer Baustein "Zoll".
-- Fachlogik: Wenn in den Destinationen Absender- oder Empfängerland außerhalb der EU liegt,
-- wird der Zollbaustein in der Angebotsprüfung verpflichtend.

ALTER TABLE offer_block_groups
    ADD COLUMN IF NOT EXISTS icon VARCHAR(80) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS color VARCHAR(20) NULL AFTER icon,
    ADD COLUMN IF NOT EXISTS is_required_offer TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active,
    ADD COLUMN IF NOT EXISTS is_required_pdf TINYINT(1) NOT NULL DEFAULT 0 AFTER is_required_offer,
    ADD COLUMN IF NOT EXISTS is_validation_relevant TINYINT(1) NOT NULL DEFAULT 1 AFTER is_required_pdf;

INSERT IGNORE INTO offer_block_groups (
    code, name, description, icon, color, default_number_prefix, sort_order,
    is_active, is_required_offer, is_required_pdf, is_validation_relevant,
    created_at, updated_at
) VALUES (
    'customs',
    'Zoll',
    'Zollinformationen und Zoll-Dienstleistungen. Wird bei Nicht-EU-Destinationen automatisch verpflichtend geprüft.',
    'file-text',
    '',
    '',
    45,
    1, 0, 0, 0,
    NOW(), NOW()
);

UPDATE offer_block_groups
SET name='Zoll',
    description='Zollinformationen und Zoll-Dienstleistungen. Wird bei Nicht-EU-Destinationen automatisch verpflichtend geprüft.',
    icon=COALESCE(NULLIF(icon,''),'file-text'),
    sort_order=45,
    is_active=1,
    is_required_offer=0,
    is_required_pdf=0,
    is_validation_relevant=0,
    updated_at=NOW()
WHERE code='customs';

INSERT IGNORE INTO offer_blocks (
    category_id, code, name, description, block_type, group_code, default_display_number,
    default_title, default_content, default_data_json, config_json,
    is_required, is_repeatable, sort_order, is_active, created_at, updated_at
)
SELECT
    COALESCE((SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1), (SELECT MIN(id) FROM offer_block_categories)),
    'customs.services',
    'Zoll',
    'Textbaustein mit strukturierter Auflistung von Zoll-Dienstleistungen. Verpflichtend, sobald Absender- oder Empfängerland außerhalb der EU liegt.',
    'custom',
    'customs',
    '',
    'Zoll',
    'Bei Sendungen in oder aus Nicht-EU-Ländern können Zollformalitäten, Dokumentenprüfungen und zusätzliche Abfertigungsleistungen erforderlich sein. Die konkrete Abwicklung erfolgt abhängig von Warenart, Ursprungsland, Zielland und den bereitgestellten Dokumenten.',
    JSON_OBJECT(
        'editor','table',
        'text_align','left',
        'table_headers', JSON_ARRAY('Zoll-Dienstleistung','Hinweis'),
        'table_rows', JSON_ARRAY(
            JSON_ARRAY('Ausfuhranmeldung / Exportabfertigung','nach Erfordernis und Datenlage'),
            JSON_ARRAY('Einfuhrabfertigung / Importverzollung','nach Erfordernis und Zielland'),
            JSON_ARRAY('Transitdokumente / T-Dokumente','bei entsprechenden Transportketten'),
            JSON_ARRAY('Dokumentenprüfung','Handelsrechnung, Packliste, Ursprungshinweise'),
            JSON_ARRAY('Zolltarifliche Klärung','nach Warenbeschreibung und Zolltarifnummer'),
            JSON_ARRAY('Kommunikation mit Zoll- und Abfertigungsstellen','aufwandsabhängig')
        ),
        'post_content','Zollabgaben, Steuern, Gebühren und behördliche Kosten sind nicht Bestandteil der Frachtkosten und werden – sofern nicht ausdrücklich anders vereinbart – separat verrechnet.',
        'loaded_from_block', true
    ),
    JSON_OBJECT('editor','table','customs_block',true),
    0,
    0,
    45,
    1,
    NOW(),
    NOW()
FROM DUAL
WHERE EXISTS (SELECT 1 FROM offer_block_categories LIMIT 1);

UPDATE offer_blocks
SET name='Zoll',
    description='Textbaustein mit strukturierter Auflistung von Zoll-Dienstleistungen. Verpflichtend, sobald Absender- oder Empfängerland außerhalb der EU liegt.',
    block_type='custom',
    group_code='customs',
    default_title='Zoll',
    config_json=JSON_OBJECT('editor','table','customs_block',true),
    is_required=0,
    is_repeatable=0,
    sort_order=45,
    is_active=1,
    updated_at=NOW()
WHERE code='customs.services';
