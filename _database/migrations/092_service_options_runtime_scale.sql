-- v376: Leistungen um Laufzeit und Staffeldaten erweitern
-- Die zentrale Leistungsdatenbasis dient weiterhin gemeinsam fuer Laufzeiten und Zusatzleistungen.
-- Neu: pro Leistung koennen eine Laufzeit und eine optionale Staffel gepflegt werden.

ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS transit_time varchar(120) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS scale_json json NULL AFTER price_note;

UPDATE offer_service_options
SET scale_json = JSON_ARRAY()
WHERE scale_json IS NULL;
