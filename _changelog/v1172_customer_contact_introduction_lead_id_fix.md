# v1172 – Vorstellungsmail: Lead-ID robust auflösen

## Behoben

Beim Versand einer Vorstellungsmail an einen Kundenkontakt konnte nach dem erfolgreichen Lead-Insert der anschließende Verlaufseintrag mit einer falschen `lead_id` angelegt werden.

Ursache: Der Audit-Wrapper kann nach einem INSERT eigene Audit-Datensätze schreiben. Dadurch ist `PDO::lastInsertId()` nicht zuverlässig die ID des neu erzeugten Leads.

## Änderung

Die Lead-ID wird jetzt nach dem Insert über die eindeutige Kombination aus `source` und `source_reference` aufgelöst:

- `source = customer_contact_introduction`
- eindeutige `source_reference`

Erst danach wird der Eintrag in `lead_entries` und `lead_mail_log` geschrieben.

## Ergebnis

Die FK-Verletzung auf `lead_entries.lead_id` tritt beim Versand der Vorstellungsmail nicht mehr auf.
