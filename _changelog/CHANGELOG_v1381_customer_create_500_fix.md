# v1381 – Fehler 500 bei Anlage eines Unternehmens behoben

## Kundenanlage

- Das Speichern eines neuen Unternehmens ist jetzt transaktional: Unternehmen, Shipping.net-Zuordnung und Translogica-Nummer werden gemeinsam gespeichert oder vollständig zurückgerollt.
- Fehler in nachgelagerten Nummernzuordnungen hinterlassen keinen teilweise angelegten Kundendatensatz mehr.
- Bei einem Speicherfehler erfolgt keine generische HTTP-500-Seite mehr, sondern eine verständliche Meldung mit eindeutiger Fehlerreferenz.
- Bereits eingegebene Formulardaten werden nach einem Fehler wiederhergestellt.
- Ein erneuter INSERT mit neuer Hauptkundennummer erfolgt nur noch bei einer echten Duplicate-Key-Kollision der Hauptkundennummer, nicht bei beliebigen SQL-Fehlern.

## Shipping.net-Schema

- Ältere Datenbankstände werden beim Aufruf der Kundenanlage automatisch geprüft und soweit gefahrlos möglich korrigiert.
- `external_address_id` wird nullable gehalten, damit eine SN-Kundennummer ohne informative SN-Adressnummer gespeichert werden kann.
- Der alte eindeutige Index auf `source + external_address_id` wird entfernt. Die SN-Adressnummer darf als reines Informationsfeld mehrfach vorkommen.
- Ein nicht eindeutiger Suchindex bleibt bestehen.
- Neue idempotente Migration: `169_customer_create_shippingnet_schema_hardening.sql`.

## Build

- Build-ID: `v1381_customer_create_500_fix`
