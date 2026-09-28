-- Ergänzende Ladezeithinweise für Haupt- und Zusatzadressen.
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS default_loading_note TEXT NULL;

ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS default_loading_note TEXT NULL;
