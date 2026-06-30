# Installation v1386

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. PHP-/OPcache und gegebenenfalls Proxy-Cache leeren.
3. Umsatzübersicht öffnen und die Zeiträume prüfen:
   - Woche → Jahr + Kalenderwoche
   - Monat → Jahr + Monat
   - Quartal → Jahr + Q1–Q4
   - Jahr → Jahr
4. Keine Datenbankmigration erforderlich.

## Beispiel-URLs

- `/admin/revenue?period=quarter&year=2025&quarter=1`
- `/admin/revenue?period=month&year=2025&month=2`
- `/admin/revenue?period=week&year=2025&week=1`
