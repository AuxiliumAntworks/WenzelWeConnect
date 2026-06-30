# v1398 – Manuelle UID-Prüfung mit Fortschritt und Wiederaufnahme

## Fehlerursache

Die manuell gestartete monatliche UID-Prüfung verarbeitete bisher sämtliche Unternehmen innerhalb eines einzigen HTTP-Requests. Bei vielen Unternehmen wartete die Oberfläche ohne sichtbaren Fortschritt. PHP-FPM-, Proxy- oder Hosting-Timeouts konnten den Request abbrechen, während der Prüflauf in der Datenbank auf `running` stehen blieb.

## Änderungen

- Manueller Start legt den Prüflauf sofort an und leitet direkt zur Einstellungsseite zurück.
- Verarbeitung erfolgt anschließend mit einem Unternehmen je kurzem AJAX-Request.
- Sichtbare Fortschrittsanzeige mit geprüft/gesamt, Prozent, gültig, ungültig und VIES-Fehlern.
- Laufende Prüfungen können über den Berichtseintrag mit „Fortsetzen“ wieder aufgenommen werden.
- Bereits festhängende laufende Monatsprüfungen werden beim erneuten manuellen Start fortgesetzt.
- Datenbank-Named-Lock verhindert parallele Verarbeitung desselben Prüflaufs.
- Die PHP-Session wird während der VIES-Abfrage freigegeben, damit andere WeConnect-Seiten nicht blockiert werden.
- Nach fünf aufeinanderfolgenden technischen VIES-Ausfällen wird der Lauf kontrolliert beendet und der Fehlerbericht versendet.
- Nach Abschluss öffnet die Oberfläche automatisch den vollständigen Prüfbericht.

## Datenbank

Keine neue Migration erforderlich. Die vorhandenen Tabellen aus Migration 173 werden weiterverwendet.
