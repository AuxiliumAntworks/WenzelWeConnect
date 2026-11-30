-- 569_improvement_suggestions_tenant.sql
-- Nutzerentscheidung GM-5 (28.11.2026, 11.3 A8): Eingangsbestätigung und Antwort an den Einreicher eines
--   Verbesserungsvorschlags gehen mit den Mailwerten (Absender, Archiv-BCC, Mailrahmen) des Mandanten, in dem der Vorschlag
--   angelegt wurde.
-- Zweck: Spalte tenant_id (NULL-fähig); neue Vorschläge speichern den Arbeitsmandanten bei der Anlage.
-- Auswirkung auf Bestandsdaten: keine Datenänderung. Ältere Vorschläge bleiben ohne Mandant und werden wie bisher mit den
--   Werten des Bestandsmandanten beantwortet. ADD COLUMN am Tabellenende (INSTANT). Wiederholbar.

ALTER TABLE improvement_suggestions ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL;
