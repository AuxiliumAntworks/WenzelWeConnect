-- v1370 – Reparatur und Härtung des Umsatzimport-Schemas
-- Idempotent für MariaDB. Behebt insbesondere Installationen, bei denen die
-- erste Migration beim reservierten Bezeichner row_number abgebrochen wurde.

ALTER TABLE revenue_import_errors
    ADD COLUMN IF NOT EXISTS source_row_number INT UNSIGNED NULL AFTER import_file_id;

ALTER TABLE revenue_import_errors
    ADD INDEX IF NOT EXISTS idx_revenue_import_error_file (import_file_id, source_row_number);

-- Sicherstellen, dass der Importlauf seine Diagnose vollständig speichern kann.
ALTER TABLE revenue_import_files
    ADD COLUMN IF NOT EXISTS error_reference VARCHAR(80) NULL AFTER error_rows,
    ADD COLUMN IF NOT EXISTS error_message TEXT NULL AFTER error_reference;

-- Die Import-ID muss als Fremdschlüssel-kompatibler BIGINT-Wert vorliegen.
ALTER TABLE revenue_facts
    MODIFY COLUMN import_file_id BIGINT UNSIGNED NOT NULL;
