-- Kundenbezogene Verbotskunden-Erklärung für zwei unabhängige Versicherungen.
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS lvs_prohibited_customer TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS svs_prohibited_customer TINYINT(1) NOT NULL DEFAULT 0;
