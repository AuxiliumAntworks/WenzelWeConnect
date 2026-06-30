-- v1174: {user.signature} robust befüllen und Fallback über verknüpften Ansprechpartner/E-Mail ermöglichen
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS signature_text TEXT NULL AFTER name;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS wenzel_contact_id INT UNSIGNED NULL AFTER name,
    ADD INDEX IF NOT EXISTS idx_users_wenzel_contact_id (wenzel_contact_id);

-- Benutzer-Ansprechpartner-Verknüpfung über gleiche E-Mail-Adresse nachziehen,
-- falls 059 noch nicht ausgeführt wurde oder damals keine Zuordnung gesetzt war.
UPDATE users u
JOIN wenzel_contacts wc
    ON LOWER(TRIM(wc.email)) = LOWER(TRIM(u.email))
   AND wc.email IS NOT NULL
   AND TRIM(wc.email) <> ''
SET u.wenzel_contact_id = wc.id,
    u.updated_at = NOW()
WHERE u.wenzel_contact_id IS NULL;

-- Signatur aus dem verknüpften Ansprechpartner in das Benutzerprofil übernehmen,
-- sofern beim Benutzer noch keine eigene User.Signatur gepflegt ist.
UPDATE users u
JOIN wenzel_contacts wc ON wc.id = u.wenzel_contact_id
SET u.signature_text = wc.signature_text,
    u.updated_at = NOW()
WHERE (u.signature_text IS NULL OR TRIM(u.signature_text) = '')
  AND wc.signature_text IS NOT NULL
  AND TRIM(wc.signature_text) <> '';

-- Zusätzlicher Fallback: gleiche E-Mail-Adresse, auch wenn keine explizite Verknüpfung besteht.
UPDATE users u
JOIN wenzel_contacts wc
    ON LOWER(TRIM(wc.email)) = LOWER(TRIM(u.email))
   AND wc.email IS NOT NULL
   AND TRIM(wc.email) <> ''
SET u.signature_text = wc.signature_text,
    u.updated_at = NOW()
WHERE (u.signature_text IS NULL OR TRIM(u.signature_text) = '')
  AND wc.signature_text IS NOT NULL
  AND TRIM(wc.signature_text) <> '';
