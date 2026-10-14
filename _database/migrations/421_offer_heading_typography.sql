-- Nutzerauftrag: Jahresofferte, Deckblatt und Einleitungsblatt. 10 pt -> 12 pt.
-- Voraussetzung: Vorlagen/Deckblatt/Einleitung aus Migrationen 414, 419 und 420.
-- Vorhandene Geometrie und ausdrücklich gespeicherte Schriftwerte erhalten.
SET @heading_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates
SET pdf_cover_layout_json = JSON_SET(pdf_cover_layout_json,
    '$.heading_case', IF(JSON_CONTAINS_PATH(pdf_cover_layout_json,'one','$.heading_case'), JSON_UNQUOTE(JSON_EXTRACT(pdf_cover_layout_json,'$.heading_case')), 'upper'),
    '$.number_font_size_pt', IF(JSON_CONTAINS_PATH(pdf_cover_layout_json,'one','$.number_font_size_pt'), JSON_EXTRACT(pdf_cover_layout_json,'$.number_font_size_pt')+0, 12))
WHERE pdf_layout_key='annual' AND pdf_cover_layout_json IS NOT NULL
  AND JSON_VALID(pdf_cover_layout_json)
  AND (NOT JSON_CONTAINS_PATH(pdf_cover_layout_json,'one','$.heading_case')
       OR NOT JSON_CONTAINS_PATH(pdf_cover_layout_json,'one','$.number_font_size_pt'));
SET SESSION innodb_lock_wait_timeout = @heading_lock_wait;
