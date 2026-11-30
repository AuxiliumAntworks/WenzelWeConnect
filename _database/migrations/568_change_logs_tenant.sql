-- 568_change_logs_tenant.sql
-- Nutzerentscheidung GM-5 (28.11.2026, Leck-Prüfung 11.1 b): Superadmins ohne Sysadmin-Recht sehen im Änderungsprotokoll
--   nur Einträge ihres Arbeitsmandanten. Dafür bekommt change_logs einen Mandantenbezug.
-- Zweck: Spalte tenant_id (NULL-fähig) und Index (tenant_id, id) für die gefilterte, absteigend sortierte Liste.
--   Neue Einträge schreibt CompactChangeLog mit dem Arbeitsmandanten; ohne Kontext (CLI, Cron) bleibt NULL.
-- Auswirkung auf Bestandsdaten: keine Datenänderung. Altdaten (live 28.11.2026 rund 868.000 Zeilen) bleiben ohne Mandant und
--   sind nur für aktive Sysadmins sichtbar. ADD COLUMN am Tabellenende ist auf MariaDB 10.11 sofort (INSTANT); der Index
--   wird ohne Schreibsperre aufgebaut. Wiederholbar.

ALTER TABLE change_logs ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL;
ALTER TABLE change_logs ADD INDEX IF NOT EXISTS idx_change_logs_tenant_id (tenant_id, id);
