# v1386 – Eindeutige Auswahl für Woche, Monat und Quartal

## Umsatzübersicht

Die Zeitraumsteuerung unter `/admin/revenue` wurde für die Presets Woche, Monat und Quartal vervollständigt.

- **Woche:** Kalenderjahr und Kalenderwoche (KW 01–52/53)
- **Monat:** Kalenderjahr und Monat (Jänner–Dezember)
- **Quartal:** Kalenderjahr und Quartal (Q1–Q4)
- **Jahr:** unverändert eindeutige Jahresauswahl
- **Benutzerdefiniert:** unverändert Von-/Bis-Datum

Die gewählten Werte werden als eigene GET-Parameter (`year`, `week`, `month`, `quarter`) geführt und wirken identisch auf Kennzahlen, Tabellen, Diagramme und Buchungslinks.

## Rückwärtskompatibilität

Bestehende URLs, die Woche, Monat oder Quartal nur über `from` und `to` definieren, bleiben gültig. Die Auswahl wird daraus automatisch abgeleitet.

## Kalenderwochen

Kalenderwochen werden nach ISO 8601 berechnet. KW 1 kann daher bereits im Dezember des vorangehenden Kalenderjahres beginnen. Jahre mit 53 Kalenderwochen werden korrekt unterstützt.

## Technik

- Keine Datenbankmigration erforderlich.
- Build-Marker: `v1386_revenue_period_selectors`
