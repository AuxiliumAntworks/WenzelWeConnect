-- v505: Hinweis zur Entsperrlogik nach Kundenversand
-- Die Spalten `sent_edit_unlocked_at` und `sent_edit_unlocked_by` werden bewusst NICHT
-- mehr per statischer Migration angelegt, weil manche MariaDB/MySQL-Setups
-- `ADD COLUMN IF NOT EXISTS` trotzdem als Note #1060 ausgeben.
--
-- Die Spalten werden sicher und idempotent im PHP-Code über db_column_exists()
-- in `wenzel_sent_offer_edit_schema_ensure()` angelegt.
--
-- Diese Migration bleibt absichtlich leer, damit bestehende Installationen
-- keine Doppelspalten-Notices erzeugen.

SELECT 1;
