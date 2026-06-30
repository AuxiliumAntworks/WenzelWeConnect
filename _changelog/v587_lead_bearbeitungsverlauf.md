# v587 – Lead-Bearbeitungsverlauf

- Beliebig viele Texteinträge je Lead ergänzt.
- Jeder Eintrag speichert Lead, Autor, Datum und Uhrzeit.
- Chronologische Timeline in der Lead-Detailansicht.
- Neuer Eintrag direkt in der Lead-Detailansicht.
- Lead `updated_at` wird bei jedem Verlaufseintrag aktualisiert.
- Audit-Ereignis `lead.entry.created` ergänzt.
- Bestehende Felder Inhalt/Ergebnis bleiben lesbar und kompatibel.
- Neue Tabelle `lead_entries`, Migration `096_lead_entries.sql`.
