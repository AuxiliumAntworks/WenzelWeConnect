# v1173 User.Signatur für verknüpfte Ansprechpartner

## Neu
- Benutzer erhalten ein Feld `signature_text` für die **User.Signatur**.
- Mailvorlagen unterstützen die Variable `{user.signature}`.
- Wenn ein Wenzel-Ansprechpartner mit einem Benutzer verknüpft ist, verwendet die PDF-/Signaturausgabe die Signatur aus dem Benutzerprofil.
- Der alte Signaturtext am Ansprechpartner bleibt nur Fallback für Ansprechpartner ohne Benutzerverknüpfung.

## UI
- `/admin/users/edit` zeigt das neue Feld **User.Signatur**.
- `/admin/settings/contacts` zeigt bei verknüpften Ansprechpartnern die User-Signatur nur lesend an und weist auf das Benutzerprofil als führende Pflegequelle hin.

## Migration
- `database/migrations/137_user_signature_text.sql`
- Bestehende Ansprechpartner-Signaturen werden einmalig in verknüpfte Benutzer übernommen, sofern beim Benutzer noch keine Signatur vorhanden ist.
