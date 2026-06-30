-- v541: Vergleich Kundendaten mit VIES-Daten

ALTER TABLE customer_vat_checks
    ADD COLUMN IF NOT EXISTS name_match_score INT NULL AFTER request_date,
    ADD COLUMN IF NOT EXISTS address_match_score INT NULL AFTER name_match_score,
    ADD COLUMN IF NOT EXISTS name_match_status VARCHAR(24) NULL AFTER address_match_score,
    ADD COLUMN IF NOT EXISTS address_match_status VARCHAR(24) NULL AFTER name_match_status,
    ADD COLUMN IF NOT EXISTS comparison_status VARCHAR(24) NULL AFTER address_match_status,
    ADD COLUMN IF NOT EXISTS comparison_summary VARCHAR(500) NULL AFTER comparison_status,
    ADD COLUMN IF NOT EXISTS system_name VARCHAR(255) NULL AFTER comparison_summary,
    ADD COLUMN IF NOT EXISTS system_address TEXT NULL AFTER system_name;
