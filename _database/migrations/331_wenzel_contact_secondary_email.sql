ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS email_secondary VARCHAR(180) NULL AFTER email;
