-- Intermodal-Zuschläge im Leistungskatalog (Nutzerauftrag 05.11.2026, Konzept fünfte Runde):
-- 1) Frachtart „Intermodal“ für Einstellungen → Leistungen; Einträge dieser Frachtart erscheinen in den
--    Bausteinen Laufzeiten/Zusatzleistungen/Zuschläge der Leistungsgruppe Intermodal.
-- 2) Vorgabe je Katalogeintrag, ob ein Zuschlag nur ausgewiesen (NULL) oder je Relation berechnet wird
--    ('per_relation'); im Angebot je Zuschlag änderbar.
-- Additiv und wiederholbar: Eine bereits vorhandene Kategorie „intermodal“ bleibt unverändert, bestehende
-- Leistungen behalten NULL (= nur ausweisen, bisheriges Verhalten).
SET @wc_intermodal_surcharges_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

INSERT IGNORE INTO offer_service_categories (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES ('intermodal', 'Intermodal', 'Laufzeiten, Zusatzleistungen und Zuschläge der Intermodalen Zustellung', 50, 1, NOW(), NOW());

ALTER TABLE offer_service_options ADD COLUMN IF NOT EXISTS relation_calculation VARCHAR(20) NULL DEFAULT NULL, ALGORITHM=INSTANT;

SET SESSION lock_wait_timeout=@wc_intermodal_surcharges_lock_wait;
