ALTER TABLE lead_mail_log
    ADD COLUMN IF NOT EXISTS bcc_email TEXT NULL AFTER cc_email;
