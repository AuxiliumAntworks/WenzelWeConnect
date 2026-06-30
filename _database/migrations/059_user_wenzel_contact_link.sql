ALTER TABLE users
    ADD COLUMN IF NOT EXISTS wenzel_contact_id INT UNSIGNED NULL AFTER name,
    ADD INDEX IF NOT EXISTS idx_users_wenzel_contact_id (wenzel_contact_id);

-- Verknüpfung über gleiche E-Mail-Adresse vorbelegen, ohne bestehende Zuordnungen zu überschreiben.
UPDATE users u
JOIN wenzel_contacts wc
    ON LOWER(TRIM(wc.email)) = LOWER(TRIM(u.email))
   AND wc.email IS NOT NULL
   AND TRIM(wc.email) <> ''
SET u.wenzel_contact_id = wc.id,
    u.updated_at = NOW()
WHERE u.wenzel_contact_id IS NULL;
