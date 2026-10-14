-- Nutzerauftrag 14.10.2026: Kopfzeile auf allen Seiten der Jahresofferte.
-- Voraussetzung: Vorlagen-/Deckblattmigrationen 414, 419 und 421 sowie kompatible PHP-Leser.
-- Nur fehlende Jahresvorlagenwerte setzen; andere Vorlagen und vorhandene Entscheidungen erhalten.
SET @repeat_heading_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates
SET pdf_cover_layout_json = JSON_SET(COALESCE(pdf_cover_layout_json, JSON_OBJECT()), '$.repeat_heading_pages', 'all_pages')
WHERE pdf_layout_key = 'annual'
  AND (pdf_cover_layout_json IS NULL OR (JSON_VALID(pdf_cover_layout_json)
       AND NOT JSON_CONTAINS_PATH(pdf_cover_layout_json, 'one', '$.repeat_heading_pages')));
SET SESSION innodb_lock_wait_timeout = @repeat_heading_lock_wait;
