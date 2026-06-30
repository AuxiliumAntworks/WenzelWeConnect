-- v121: Baustein "Destinationen" als strukturierter Baustein für Abhol- und Lieferadresse
-- Keine neue Tabelle nötig: Speicherung erfolgt in offer_blocks.default_data_json bzw. offer_block_instances.data_json.

INSERT IGNORE INTO offer_blocks (
    category_id,
    code,
    name,
    description,
    block_type,
    group_code,
    default_display_number,
    default_title,
    default_content,
    default_data_json,
    config_json,
    is_required,
    is_repeatable,
    sort_order,
    is_active,
    created_at,
    updated_at
)
SELECT
    c.id,
    'route.destinations',
    'Destinationen',
    'Schlanker strukturierter Baustein für Abholadresse und Lieferadresse.',
    'custom',
    COALESCE((SELECT code FROM offer_block_groups WHERE code='route' LIMIT 1), (SELECT code FROM offer_block_groups WHERE is_active=1 ORDER BY sort_order, id LIMIT 1)),
    '3.1',
    'Destinationen',
    '',
    JSON_OBJECT(
        'destinations', JSON_OBJECT(
            'pickup', JSON_OBJECT(
                'type','pickup',
                'label','Abholadresse',
                'name','',
                'street','',
                'zip','',
                'city','',
                'country','AT'
            ),
            'delivery', JSON_OBJECT(
                'type','delivery',
                'label','Lieferadresse',
                'name','',
                'street','',
                'zip','',
                'city','',
                'country','AT'
            )
        ),
        'loaded_from_block', true
    ),
    JSON_OBJECT('editor','destination'),
    0,
    1,
    35,
    1,
    NOW(),
    NOW()
FROM offer_block_categories c
WHERE c.code='freight'
LIMIT 1;

-- Falls die Baustein-Spalten aus späteren Migrationen vorhanden sind, Werte ergänzen.
UPDATE offer_blocks
SET config_json = JSON_OBJECT('editor','destination'),
    default_title = COALESCE(NULLIF(default_title,''), 'Destinationen'),
    updated_at = NOW()
WHERE code='route.destinations';
