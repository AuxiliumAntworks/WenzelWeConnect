# v1174 User.Signatur Platzhalter-Fix

- `{user.signature}` wird nicht mehr nur aus dem aktuell übergebenen User-Array gelesen.
- Die Signatur wird bei Bedarf direkt aus `users.signature_text` nachgeladen.
- Fallback: Wenn keine User.Signatur gepflegt ist, wird die Signatur des verknüpften Wenzel-Ansprechpartners verwendet.
- Zusätzlicher Fallback: Wenn keine explizite Verknüpfung besteht, wird der Wenzel-Ansprechpartner über die gleiche E-Mail-Adresse gesucht.
- Neue Migration `138_user_signature_backfill_fallback.sql` zieht bestehende Ansprechpartner-Signaturen in Benutzerprofile nach.
