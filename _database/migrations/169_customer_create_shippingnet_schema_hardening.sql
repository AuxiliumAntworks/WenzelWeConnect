-- v1381 Kundenanlage: Shipping.net-Schema gegen ältere Datenbankstände härten.
-- SN-Kundennummer = Zuordnungsschlüssel; SN-Adressnummer = rein informativ.

ALTER TABLE customer_external_ids
    MODIFY external_address_id VARCHAR(190) NULL;

ALTER TABLE customer_external_ids
    DROP INDEX IF EXISTS uq_customer_external_source_address;

ALTER TABLE customer_external_ids
    ADD INDEX IF NOT EXISTS idx_customer_external_source_address (source, external_address_id);
