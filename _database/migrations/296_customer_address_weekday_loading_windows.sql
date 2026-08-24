-- Mehrere Abhol-/Anlieferzeitfenster je Werktag für Haupt- und Zusatzadressen.

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS default_loading_schedule_json JSON NULL AFTER default_loading_time_to;

ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS default_loading_schedule_json JSON NULL AFTER default_loading_time_to;
