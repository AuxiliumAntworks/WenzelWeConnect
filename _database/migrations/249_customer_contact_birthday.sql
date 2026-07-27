ALTER TABLE customer_contacts
    ADD COLUMN IF NOT EXISTS birthday DATE NULL AFTER mobile;
