# v1176 – User.Signatur exakt mit Zeilenumbrüchen ausgeben

## Behoben

`{user.signature}` konnte in Vorstellungsmails nicht exakt der gespeicherten User.Signatur entsprechen. Besonders mehrzeilige Signaturen wurden durch Editor.js-/Plaintext-Konvertierung teilweise normalisiert, wodurch Zeilen wie Telefon, E-Mail und Web zusammenlaufen konnten.

## Geändert

- Signaturtext wird zeilenumbruchsicher aus `users.signature_text` gelesen.
- Editor.js-, HTML- und Plaintext-Signaturen werden mit erhaltenen Zeilenumbrüchen normalisiert.
- Beim Einsetzen von `{user.signature}` in Editor.js-Mailvorlagen wird die Signatur in eigene Absatzblöcke aufgelöst.
- Keine automatische Neuzusammensetzung aus Name, Funktion, Telefonnummer oder E-Mail.
- Fallback auf Ansprechpartner-Signatur bleibt nur dann aktiv, wenn beim Benutzer keine eigene Signatur hinterlegt ist.

## Betroffen

- Vorstellungsmail an Kundenkontakt
- Mailvorlagen mit `{user.signature}`
- globale Mail-Signatur mit `{user.signature}`
