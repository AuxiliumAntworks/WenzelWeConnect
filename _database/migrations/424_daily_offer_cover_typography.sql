-- Tagespreis-Deckblatt-Schrift wie Jahresofferte; bereits ausgeführte Migration 423 nicht ändern.
-- Nur den ursprünglich bereitgestellten 20-pt-Standard korrigieren; eigene Werte erhalten.
UPDATE offer_templates
SET pdf_cover_layout_json = JSON_SET(
    pdf_cover_layout_json,
    '$.heading_top_number_font_size_pt', 12,
    '$.heading_top_case', 'upper'
), updated_at = CURRENT_TIMESTAMP
WHERE pdf_layout_key = 'daily'
  AND JSON_VALID(pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(pdf_cover_layout_json, '$.layout')) = 'heading_top'
  AND (JSON_EXTRACT(pdf_cover_layout_json, '$.heading_top_number_font_size_pt') IS NULL
       OR JSON_EXTRACT(pdf_cover_layout_json, '$.heading_top_number_font_size_pt') = 20)
  AND JSON_EXTRACT(pdf_cover_layout_json, '$.heading_top_case') IS NULL;
