-- 517_drop_cas_crm_mssql_address_tables.sql
-- Nutzerauftrag 18.11.2026: Die frühere MSSQL-Anbindung an das CAS-CRM (Seite „MSSQL-Datenbank“, Adressjobs,
-- Kundendaten-Vergleich, Cron mssql-address-jobs) ist entfernt. Die Verbindung zu Translogica läuft künftig
-- über die .env-Schlüssel TRANSLOGICA_*. Die drei nur von der Altfunktion genutzten Tabellen werden gelöscht.
-- Auswirkung auf Bestandsdaten: mssql_address_jobs (Job-Protokoll), mssql_address_completions (Merker
-- ergänzter CAS-CRM-Adressen) und mssql_address_number_errors (Nummernkonflikte CAS-CRM ↔ WeConnect) entfallen.
-- Letzte Änderung produktiv am 14.07.2026. Die Zeilen sind vorab außerhalb des Projektordners gesichert.
-- Keine Fremdschlüssel von oder auf diese Tabellen (produktiv geprüft 18.11.2026).
-- Reihenfolge: erst den Code ohne Altfunktion hochladen, dann diese Migration ausführen, damit die alten
-- Laufzeit-Installer die Tabellen nicht wieder anlegen. Wiederholbar (IF EXISTS).
DROP TABLE IF EXISTS mssql_address_jobs;
DROP TABLE IF EXISTS mssql_address_completions;
DROP TABLE IF EXISTS mssql_address_number_errors;
