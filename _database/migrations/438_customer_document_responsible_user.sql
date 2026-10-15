-- Additive, no backfill: NULL keeps the original creator as correspondence contact.
-- Keep the reference if an account is deleted; never silently substitute another signer.
ALTER TABLE customer_documents
    ADD COLUMN IF NOT EXISTS responsible_user_id INT UNSIGNED NULL,
    ALGORITHM=INSTANT;
