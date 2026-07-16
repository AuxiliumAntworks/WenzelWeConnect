-- Niederlassungen als Angebotsempfänger und Zuordnung von Ansprechpartnern.
-- NULL steht in beiden Tabellen weiterhin für die Hauptadresse des Unternehmens.

ALTER TABLE customer_contacts
    ADD COLUMN customer_address_id INT UNSIGNED NULL AFTER customer_id,
    ADD INDEX idx_customer_contacts_address (customer_address_id),
    ADD CONSTRAINT fk_customer_contacts_address
        FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL;

ALTER TABLE offers
    ADD COLUMN customer_address_id INT UNSIGNED NULL AFTER customer_id,
    ADD INDEX idx_offers_customer_address (customer_address_id),
    ADD CONSTRAINT fk_offers_customer_address
        FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL;
