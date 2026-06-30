-- v1173: User.Signatur für verknüpfte Wenzel-Ansprechpartner
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS signature_text TEXT NULL AFTER name;

-- Bestehende Ansprechpartner-Signaturen einmalig in das verknüpfte Benutzerprofil übernehmen,
-- sofern dort noch keine User.Signatur gepflegt wurde.
UPDATE users u
JOIN wenzel_contacts wc ON wc.id = u.wenzel_contact_id
SET u.signature_text = wc.signature_text,
    u.updated_at = NOW()
WHERE (u.signature_text IS NULL OR TRIM(u.signature_text) = '')
  AND wc.signature_text IS NOT NULL
  AND TRIM(wc.signature_text) <> '';
