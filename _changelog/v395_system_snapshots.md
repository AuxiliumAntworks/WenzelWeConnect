# v395 System-Snapshots für Rückgängig-Funktion

## Neu
- Migration `096_system_snapshots.sql` ergänzt.
- Neue Tabelle `system_snapshots` für manuelle System-Snapshots.
- Neuer Berechtigungscode `logging.snapshot`.
- Button „System-Snapshot“ im Bereich `/admin/settings/logging`.
- Snapshot-Dateien werden unter `storage/audit_snapshots/` als komprimierte JSON-Datei abgelegt.

## Rückgängig-Basis verbessert
- Vor POST-Speicherungen werden erkannte Datensätze automatisch als Vorher-Snapshot in `change_logs` protokolliert.
- Unterstützte Startpunkte:
  - Angebote
  - Kunden
  - Benutzer
  - Rollen
  - Angebots-/Baustein-Kontexte, soweit eine Datensatz-ID vorhanden ist
- Dadurch kann die bestehende Wiederherstellen-Funktion häufiger mit vollständigen Vorher-Werten arbeiten.

## Hinweise
- Vollständige System-Snapshots sind technische Sicherungspunkte und dienen als Sicherheitsnetz vor größeren Änderungen.
- Feldgenaues Rückgängig läuft weiterhin über `change_logs.before_data`.
