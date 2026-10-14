-- Nutzerauftrag 14.10.2026: nur Angebot / Nummer der Tagespreisofferte positionieren.
-- Keine Schemaänderung. Wiederholung und eigene bereits positionierte Layouts bleiben erhalten.
UPDATE offer_templates
SET pdf_cover_layout_json = JSON_SET(
    COALESCE(pdf_cover_layout_json, '{}'),
    '$.layout', 'heading_top', '$.left_mm', 20, '$.top_mm', 15,
    '$.heading_top_number_font_size_pt', 20
), updated_at = CURRENT_TIMESTAMP
WHERE pdf_layout_key = 'daily'
  AND (pdf_cover_layout_json IS NULL
       OR (JSON_VALID(pdf_cover_layout_json)
           AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(pdf_cover_layout_json, '$.layout')), 'legacy') = 'legacy'));
