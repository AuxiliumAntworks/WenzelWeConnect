ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL AFTER updated_at,
    ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL AFTER deleted_at,
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_deleted_at (deleted_at);
