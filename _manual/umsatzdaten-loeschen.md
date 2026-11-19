# Umsatzdaten löschen (19.11.2026)

Nutzerauftrag: alle zugeordneten Umsätze löschen. Entschieden: alle Umsatzbuchungen und Importläufe löschen,
Zuordnungsschlüssel (`customer_external_ids`) und Importprofile behalten, gesamter Bestand.

- Migration `523_revenue_data_reset.sql` leert `revenue_facts`, `revenue_import_errors`, `revenue_import_files`.
  Inhalt einzeln ausführen (nicht `tools/migrate.php migrate`).
- Produktivstand vorher (lesend): 44.286 Buchungen (10.874 zugeordnet), 3 Importläufe, 0 Fehlerzeilen.
- Sicherung: `../WeConnect-Sicherungen/20261119-umsatzdaten-loeschen/` mit Rücksicherungsanleitung.
- Archivierte CSV-Dateien: Nach Nutzerfreigabe vom 19.11.2026 hat der Agent sie per SFTP gesichert und auf dem Server gelöscht: `S_UMSATZ_TEST_SHIPPINGNET_BIS_2025.csv` und `Translogica_Umsaetze_2010-2025.csv` (SHA-256 gleich den gespeicherten Importwerten). Die Smoketest-Datei lag nicht mehr auf dem Server. `processing/…_OrgUnits.csv` blieb unverändert. Das Verzeichnis ist danach leer (geprüft). Lokal gab es keine Kopien. Sicherung unter `dateien/` im Sicherungsordner.
- Ein Umsatzimport ist im aktuellen Codestand nicht vorhanden (`public/cron/revenue-import/` leer); neue Umsätze
  kommen erst mit dem Translogica-Umsatzteil bzw. einem neuen Import.
- Folgeauftrag „Umsatzmodul mandantenfähig“: siehe Projektauftrag Mandantenfähigkeit.
