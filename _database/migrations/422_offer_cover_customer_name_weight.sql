-- Nutzerauftrag 14.10.2026: Nur Jahresofferte, Kundenfirmenname auf dem Deckblatt fett.
-- Voraussetzung: Vorlagen-/Deckblattmigrationen 414, 419 und 421 sowie kompatible PHP-Leser.
-- Vorhandene Geometrie, andere Vorlagen und ausdrücklich gespeicherte Schriftstärke erhalten.
SET @customer_weight_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates
SET pdf_cover_layout_json = JSON_SET(pdf_cover_layout_json, '$.customer_name_weight', 'bold')
WHERE pdf_layout_key = 'annual' AND pdf_cover_layout_json IS NOT NULL
  AND JSON_VALID(pdf_cover_layout_json)
  AND NOT JSON_CONTAINS_PATH(pdf_cover_layout_json, 'one', '$.customer_name_weight');
SET SESSION innodb_lock_wait_timeout = @customer_weight_lock_wait;
