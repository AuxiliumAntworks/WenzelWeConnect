# v396 – Protokollierung ohne System-Snapshot

## Geändert
- Separater System-Snapshot aus der Protokollierungslogik entfernt.
- Der relevante Stand **vor dem Speichern** wird direkt in `change_logs.before_data` erfasst.
- Eingereichte neue Werte werden, soweit dem Datensatz zuordenbar, in `change_logs.after_data` abgelegt.
- Rückgängig-Funktion nutzt weiterhin den Vorher-Stand aus dem jeweiligen Änderungsprotokoll.

## UI
- Snapshot-Button aus `/admin/settings/logging` entfernt.
- Snapshot-Hinweise durch Vorher-Stand-Hinweise ersetzt.
- Fehlermeldung auf „Vorher-Stand fehlt“ angepasst.

## Migration
- `096_change_logging_before_save_refactor.sql` ergänzt.
- Die frühere System-Snapshot-Migration wird nicht mehr ausgeliefert.
- Keine destruktive Datenbankänderung: Bereits bestehende Tabellen bleiben unangetastet.
