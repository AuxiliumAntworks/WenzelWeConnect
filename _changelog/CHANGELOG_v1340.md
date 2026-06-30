# v1340 – Kontaktdaten des Lead-Ansprechpartners

## Lead-Detailansicht

Auf `/admin/leads/show?id=...` wird der zugeordnete Kundenkontakt in der rechten Informationsspalte vollständig dargestellt:

- Name inklusive Titel
- Funktion und Abteilung
- Telefonnummer
- Mobilnummer
- E-Mail-Adresse

Der Name führt direkt zum Ansprechpartner-Datensatz. Telefonnummern verwenden `tel:`-Links, E-Mail-Adressen `mailto:`-Links.

## Technik

- Lead-Detailabfrage um Ansprechpartner-ID, Titel, Funktion und Abteilung erweitert.
- Kontaktkanäle erhalten eindeutige Bezeichnungen für Telefon, Mobil und E-Mail.
- Leere Kontaktdaten werden weiterhin nicht ausgegeben.
- Keine Datenbankmigration erforderlich.
