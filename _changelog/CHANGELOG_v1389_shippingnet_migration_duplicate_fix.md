# v1389 – Shipping.net-Migration ohne doppelte Spaltenhinweise

## Korrektur

- Die Migration `172_shippingnet_company_import_automation.sql` hat die vier Mailberichtsspalten bereits innerhalb von `CREATE TABLE` angelegt und anschließend nochmals über `ADD COLUMN IF NOT EXISTS` geprüft.
- MariaDB/phpMyAdmin meldete deshalb die Hinweise `#1060 Doppelter Spaltenname`, obwohl die Migration fachlich erfolgreich war.
- Die nachgelagerten Schema-Reparaturen prüfen nun `information_schema.COLUMNS` und führen `ALTER TABLE` ausschließlich aus, wenn eine Spalte tatsächlich fehlt.
- Dieselbe saubere Prüfung wurde auch für `check_source`, `source_import_id` und den Index `idx_customer_vat_checks_import` umgesetzt.
- Die Migration bleibt damit für Neuinstallationen, bereits vollständig migrierte Systeme und unvollständige Zwischenstände idempotent.

## Datenbestand

- Es werden keine vorhandenen Daten geändert oder gelöscht.
- Wenn Migration 172 bereits nur mit den genannten Hinweisen durchgelaufen ist, ist keine erneute Datenbankänderung erforderlich.
