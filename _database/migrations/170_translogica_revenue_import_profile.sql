-- v1382 Translogica-Umsatzimportprofil für saubere Header-CSV-Dateien
-- Erstellt aus Translogica_Umsaetze_2010-2025.csv.
-- S_CUSTOMERNO ist der alleinige Umsatz-Zuordnungsschlüssel.
-- S_ID_TRANSLOGICA_ADR bleibt Referenz-/Prüfinformation; SOURCE_LINE wird nicht importiert.

INSERT INTO revenue_import_profiles (
    name, source_mode, fixed_source, version_no, filename_pattern, delimiter_char,
    enclosure_char, escape_char, encoding_name, has_header, parser_mode,
    tail_field_count, tail_headers_json, mapping_json, required_fields_json,
    detection_json, is_active, created_at, updated_at
) VALUES (
    'Translogica Umsatzexport (Header-CSV)',
    'fixed', 'translogica', 1,
    '^Translogica[_ -]+Umsaetze(?:[_ -].*)?\\.csv$',
    ',', '"', '\\', 'UTF-8', 1, 'header',
    NULL, '[]',
    '{"external_revenue_id":"S_UMSATZ_ID","source_customer_number":"S_CUSTOMERNO","external_address_id_translogica":"S_ID_TRANSLOGICA_ADR","source_customer_name":"S_KUNDE","source_team":"S_TEAM","source_dispatcher":"S_DISPATCHER","period_month":"S_DATE","revenue":"S_TOTAL_SALES","costs":"S_TOTAL_COSTS","contribution_margin":"S_CONTRIBUTIONMARGIN","contribution_margin_percent":"S_CONTRIBUTIONMARGIN_PERCENT"}',
    '["source","external_revenue_id","source_customer_number","period_month","revenue","costs","contribution_margin"]',
    '{"required_headers":["S_UMSATZ_ID","S_CUSTOMERNO","S_DATE","S_TOTAL_SALES","S_TOTAL_COSTS","S_CONTRIBUTIONMARGIN","S_SOURCE"],"any_headers":["S_ID_TRANSLOGICA_ADR","S_KUNDE"],"priority":250,"max_error_ratio":0.01}',
    1, NOW(), NOW()
)
ON DUPLICATE KEY UPDATE
    source_mode=VALUES(source_mode),
    fixed_source=VALUES(fixed_source),
    filename_pattern=VALUES(filename_pattern),
    delimiter_char=VALUES(delimiter_char),
    enclosure_char=VALUES(enclosure_char),
    escape_char=VALUES(escape_char),
    encoding_name=VALUES(encoding_name),
    has_header=VALUES(has_header),
    parser_mode=VALUES(parser_mode),
    tail_field_count=VALUES(tail_field_count),
    tail_headers_json=VALUES(tail_headers_json),
    mapping_json=VALUES(mapping_json),
    required_fields_json=VALUES(required_fields_json),
    detection_json=VALUES(detection_json),
    is_active=1,
    updated_at=NOW();

-- Bereits importierte Translogica-Buchungen nach der neuen verbindlichen Logik
-- ausschließlich über S_CUSTOMERNO neu zuordnen. Mehrdeutige Kundennummern bleiben offen.
UPDATE revenue_facts
SET customer_external_id=NULL, customer_id=NULL, customer_address_id=NULL, updated_at=NOW()
WHERE source='translogica';

UPDATE revenue_facts rf
JOIN (
    SELECT
        UPPER(REPLACE(TRIM(source_customer_number), ' ', '')) AS customer_key,
        MIN(id) AS mapping_id,
        MIN(customer_id) AS customer_id,
        MIN(customer_address_id) AS customer_address_id
    FROM customer_external_ids
    WHERE source='translogica'
      AND is_active=1
      AND source_customer_number IS NOT NULL
      AND TRIM(source_customer_number)<>''
    GROUP BY UPPER(REPLACE(TRIM(source_customer_number), ' ', ''))
    HAVING COUNT(*)=1
) mapping
  ON mapping.customer_key=UPPER(REPLACE(TRIM(rf.source_customer_number), ' ', ''))
SET rf.customer_external_id=mapping.mapping_id,
    rf.customer_id=mapping.customer_id,
    rf.customer_address_id=mapping.customer_address_id,
    rf.updated_at=NOW()
WHERE rf.source='translogica'
  AND rf.source_customer_number IS NOT NULL
  AND TRIM(rf.source_customer_number)<>'';
