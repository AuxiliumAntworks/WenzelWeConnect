# v1370 – Umsatzimport: produktionsfester Diagnose- und Datenbankpfad

- Gesamten technischen Umsatzimport vollständig vom globalen SQL-Audit getrennt.
- Datenbankschema vor dem Import verbindlich geprüft.
- Neue Reparaturmigration `165_revenue_import_schema_repair.sql` für unvollständige Erstinstallationen.
- Importphase wird bei jedem Fehler protokolliert und im Cron-JSON ausgegeben.
- PDO-/SQLSTATE-/Treiberfehler werden einschließlich Exception-Kette gespeichert.
- Wiederkehrende identische Datenbankfehler brechen nach drei Zeilen sofort mit klarer Ursache ab.
- Importlauf-ID vor dem ersten Umsatz-UPSERT erneut gegen die Datenbank validiert.
- Textfelder werden UTF-8-bereinigt und passend zur Datenbanklänge normalisiert.
- Build-ID wird im Cron-Ergebnis ausgegeben, um veraltete Deployments oder OPcache eindeutig zu erkennen.
