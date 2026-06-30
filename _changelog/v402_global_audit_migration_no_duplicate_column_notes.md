# v402 – Globale Audit-Migration ohne Duplicate-Column-Notes

## Korrigiert
- Migration `098_global_db_audit_layer.sql` erzeugt keine `#1060 Doppelter Spaltenname`-Notes mehr.
- `ADD COLUMN IF NOT EXISTS` wurde durch explizite `INFORMATION_SCHEMA`-Prüfungen ersetzt.
- Die Migration bleibt mehrfach ausführbar und kompatibel mit bestehenden `change_logs`-Tabellen.

## Hintergrund
Einige MySQL-/MariaDB-Umgebungen geben trotz `IF NOT EXISTS` weiterhin Notes aus. Die neue Variante führt `ALTER TABLE` nur aus, wenn die Spalte wirklich fehlt.
