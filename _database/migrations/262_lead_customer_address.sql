-- Ordnet einen Lead optional einer konkreten Kundenadresse/Niederlassung zu.
-- NULL steht wie bei Angeboten und Ansprechpartnern für die Hauptadresse.

ALTER TABLE leads
    ADD COLUMN IF NOT EXISTS customer_address_id INT UNSIGNED NULL AFTER customer_id,
    ADD INDEX IF NOT EXISTS idx_leads_customer_address (customer_address_id),
    ADD CONSTRAINT fk_leads_customer_address
        FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL;
