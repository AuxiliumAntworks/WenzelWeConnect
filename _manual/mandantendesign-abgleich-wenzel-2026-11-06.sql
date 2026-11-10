-- Mandantendesign (06.11.2026, Nutzerentscheidung „heutige Werte übernehmen“): Wenzels eigenes Designprofil (scope 1)
-- auf die heute gültigen Einstellungen (offer_settings) abgleichen, damit sich beim Einschalten von
-- TENANT_DESIGN_PARAMETERS für Wenzel nichts ändert. 10 Werte in values_json von scope_id=1; Grundwert (0) und
-- andere Mandanten unverändert. Wiederholbar (setzt dieselben Werte).
UPDATE tenant_design_parameter_profiles
SET values_json = JSON_SET(values_json,
    '$.pdf_footer_left_template', '{"blocks":[{"type":"paragraph","data":{"text":"{{offer_number}} \\/ {{offer_date}} \\/ {{customer_name}}"}}]}',
    '$.pdf_customer_logo_max_height_mm', '18',
    '$.pdf_line_01_color', '#82BC21',
    '$.pdf_line_01_width_mm', '0.35',
    '$.pdf_line_02_color', '#82BC21',
    '$.pdf_line_02_width_mm', '0.35',
    '$.pdf_freight_matrix_large_row_padding_mm', '0.35',
    '$.pdf_freight_matrix_row_spacing_tiers', '[{"from_rows":15,"padding_mm":0.5},{"from_rows":20,"padding_mm":0.35}]',
    '$.pdf_destination_pickup_icon', 'upload',
    '$.pdf_destination_delivery_icon', 'download'),
    revision = revision + 1
WHERE scope_id = 1;
