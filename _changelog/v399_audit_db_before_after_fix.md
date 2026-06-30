# v399 Audit: echte DB-Vorher/Nachher-Erkennung

## Problem
Die Protokollierung erkannte weiterhin falsche Änderungen, weil der Vergleich zu stark auf Formular-/POST-Werten basierte. Dadurch wurden unveränderte mitgesendete Felder gezählt, während tatsächlich geänderte Felder wie „Interne Notiz“ nicht zuverlässig erschienen.

## Änderung
- Audit startet jetzt direkt am Request-Beginn, nicht erst im Shutdown.
- Vorher-Stand wird vor der Speicherlogik aus der Datenbank gelesen.
- Nachher-Stand wird nach dem Speichern per Shutdown-Hook erneut aus der Datenbank gelesen.
- Protokolliert werden nur echte DB-Unterschiede.
- Technische Felder wie `updated_at` und `updated_by` werden ignoriert.
- Reine POST-Grundprotokolle werden bei eindeutig erkannten Datensatzänderungen nicht mehr zusätzlich erzeugt.
- System-Snapshot-Button bleibt entfernt.

## Ergebnis
Eine Änderung an `offers.internal_note` erscheint als genau eine Änderung: „Interne Notiz“ mit Vorher/Nachher-Wert.
