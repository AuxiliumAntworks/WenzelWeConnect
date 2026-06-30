# v392 Protokollierung & Nachverfolgung

## Neu
- Neuer Einstellungs-Hauptbereich **Protokollierung**.
- Neue Tabelle `change_logs` für zentrale Änderungsprotokolle.
- Grundprotokollierung aller POST-Änderungsversuche mit Benutzer, Zeitpunkt, URL, Methode, IP, User-Agent und Feldliste.
- Snapshot-basierte Rückgängig-Funktion für unterstützte Änderungen.
- Neue Berechtigungen:
  - `logging.view`
  - `logging.revert`

## Umsetzung
- Neuer Menüpunkt `/admin/settings/logging`.
- Übersicht mit Suche, Bereichsfilter und Rückgängig-Aktion.
- `Audit::change()` für Vorher-/Nachher-Snapshots.
- `Audit::restore()` für Wiederherstellung aus vollständigem Vorher-Snapshot.
- Erste Snapshot-Integration bei Benutzeränderungen.

## Architekturhinweis
Die POST-Grundprotokollierung greift systemweit. Für vollständiges feldgenaues Rückgängig in jedem Modul müssen bestehende Speicherstellen schrittweise auf `Audit::change()` umgestellt werden. Die Basis dafür ist mit v392 vorhanden.
