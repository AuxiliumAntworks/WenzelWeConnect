# Changelog v1333 – Lead-Aktivitäten in Europe/Vienna

## Korrektur

- Die Anwendung setzt ihre PHP-Zeitzone nun verbindlich auf `Europe/Vienna`.
- Die MariaDB-Verbindung erhält pro Session den aktuell gültigen Wiener UTC-Offset. Dadurch verwenden `NOW()` und PHP künftig dieselbe Geschäftszeit.
- Outlook-E-Mail-Zeitstempel werden beim Import ausdrücklich nach `Europe/Vienna` konvertiert und nicht mehr über die Hosting-Standardzeitzone.
- Bereits vor v1333 importierte Outlook-E-Mail-Leads werden bei der Anzeige rückwärtskompatibel als frühere UTC-Werte erkannt und korrekt in Wiener Zeit dargestellt.
- Die korrigierte Lead-Zeitdarstellung wird in der Kundenansicht, der Lead-Liste und der Lead-Detailansicht verwendet.
- Im Bereich „Leads & Aktivitäten“ wird die verwendete Zeitzone ausgewiesen.

## Konfiguration

- Neue optionale Einstellung in `.env`: `APP_TIMEZONE=Europe/Vienna`.
- Ohne Eintrag wird automatisch `Europe/Vienna` verwendet.

## Datenbank

- Keine Migration erforderlich.
- Keine bestehenden Zeitwerte werden physisch verändert.
