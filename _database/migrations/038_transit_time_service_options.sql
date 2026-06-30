-- v135: Baustein Laufzeiten als strukturierte Leistungs-Auswahl
-- Keine neuen Tabellen notwendig; Speicherung erfolgt in default_data_json/data_json.

UPDATE offer_blocks
SET
    config_json = JSON_OBJECT('editor', 'service_options'),
    default_data_json = JSON_OBJECT(
        'amount', '',
        'percent', '',
        'source_url', '',
        'adjustment_timing', '',
        'free_fields', JSON_OBJECT('field_1', '', 'field_2', ''),
        'scale_headers', JSON_ARRAY('Staffel', 'Wert', 'Hinweis'),
        'scale_rows', JSON_ARRAY(),
        'table_headers', JSON_ARRAY(),
        'table_rows', JSON_ARRAY(),
        'destinations', JSON_OBJECT(),
        'service_options', JSON_ARRAY(
            JSON_OBJECT(
                'title', 'Standard Stückgut Österreich',
                'description', 'Regellaufzeit gemäß Vereinbarung. Die konkrete Laufzeit ist abhängig von Abhol- und Zustellgebiet sowie Sendungsstruktur.',
                'price_mode', 'absolute',
                'price_value', '',
                'countries', JSON_ARRAY('AT')
            )
        ),
        'loaded_from_block', true
    ),
    updated_at = NOW()
WHERE code IN ('surcharge.transit_time', 'transit_time');
