# v1180 PDF Ansprechpartner nur Kontaktdaten

## Änderung

Im PDF werden im Abschnitt Ansprechpartner/Auftragskontakt wieder ausschließlich die Kontaktdaten ausgegeben:

- Name
- Funktion/Rolle
- E-Mail
- Telefon/Mobil

Die vollständige gespeicherte Benutzer-/Mail-Signatur wird dort nicht mehr verwendet.

## Abgrenzung

Die vollständige Signatur bleibt weiterhin für die eigentliche Angebots-Signatur auf Seite 2 bzw. für `{{wenzel_signature}}` / `{{wenzel_signatur}}` relevant.

## Technisch

- Neue Trennung zwischen Kontaktzeilen und Signaturzeilen.
- `offer_contact_display_lines()` liefert nur Kontaktdaten.
- `offer_signature_display_lines()` verwendet die vollständige Signatur nur im Signaturbereich.
