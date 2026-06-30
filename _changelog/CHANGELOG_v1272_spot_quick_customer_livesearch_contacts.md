# v1272 – Preisanfrage: Kunde optional mit Livesuche und passende Ansprechpartner

## Änderungen

- Schnell-Preisanfrage unter `/admin/offers/price-requests/create` überarbeitet.
- Kunde bleibt optional: Auswahl „Kein Kunde“ oder Livesuche über Kundenstamm.
- Ansprechpartner-Auswahl ist zunächst deaktiviert, solange kein Kunde gewählt ist.
- Nach Kundenauswahl werden nur Ansprechpartner dieses Kunden angezeigt.
- Beim Wechsel auf „Ohne Kunde“ wird der Ansprechpartner automatisch geleert.
- Serverseitige Validierung ergänzt: Ein Ansprechpartner darf nur gespeichert werden, wenn er zum ausgewählten Kunden gehört.
- Kein Datenbankschema geändert.

## Build

`v1272_spot_quick_customer_livesearch_contacts`
