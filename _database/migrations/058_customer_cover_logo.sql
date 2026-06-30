ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS customer_logo_path VARCHAR(255) NULL AFTER internal_note;
