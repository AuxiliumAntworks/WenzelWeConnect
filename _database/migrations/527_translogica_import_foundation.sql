-- 527_translogica_import_foundation.sql
-- Nutzerauftrag 19.11.2026 (echter Translogica-Import, Konzept `_docs/translogica-import-konzept.md`, Paket A). Alle Mandanten.
-- 1. customer_external_ids.tenant_id: TL-Nummer je Mandant (Entscheidung 7). Vorhandene Translogica-Einträge (aus CAS, 734)
--    erhalten den Mandanten Wenzel (tenant_id 1, Nutzerentscheidung 19.11.2026); andere Quellen bleiben ohne Mandant (NULL).
-- 2. is_billing an customers (Hauptadresse) und customer_addresses: Kennzeichen „Rechnungsadresse“ zusätzlich zur Adressart.
-- 3. translogica_import_runs / translogica_import_log: Import-Läufe (Trockenlauf, Schreiben, Rücknahme) und Zeilenprotokoll
--    mit Vor- und Nachwerten für die Rücknahme.
-- 4. translogica_row_decisions: Entscheidung je Mandant und TL-Nummer (Freigeben, Ausschließen, Zuordnen).
-- Auswirkung auf Bestandsdaten: nur Punkt 1 setzt tenant_id = 1 bei source = 'translogica' AND tenant_id IS NULL (Sicherung
-- der betroffenen IDs vor der Ausführung). Neue Spalten sonst leer bzw. 0. Additiv, wiederholbar.
SET @wc_tl_import_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

ALTER TABLE customer_external_ids
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER source;
ALTER TABLE customer_external_ids
    ADD INDEX IF NOT EXISTS idx_customer_external_source_tenant_number (source, tenant_id, source_customer_number);
UPDATE customer_external_ids SET tenant_id = 1 WHERE source = 'translogica' AND tenant_id IS NULL;

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS is_billing TINYINT(1) NOT NULL DEFAULT 0,
    ALGORITHM=INSTANT;
ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS is_billing TINYINT(1) NOT NULL DEFAULT 0,
    ALGORITHM=INSTANT;

CREATE TABLE IF NOT EXISTS translogica_import_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    mode VARCHAR(20) NOT NULL,
    stage VARCHAR(20) NOT NULL DEFAULT '',
    tenant_id INT UNSIGNED NULL,
    row_limit INT UNSIGNED NULL,
    tl_customer_no VARCHAR(40) NULL,
    undo_of_run_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    requested_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    heartbeat_at DATETIME NULL,
    message VARCHAR(500) NULL,
    error_text TEXT NULL,
    summary_json LONGTEXT NULL,
    PRIMARY KEY (id),
    KEY idx_translogica_import_runs_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_import_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id BIGINT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    tl_customer_no VARCHAR(40) NOT NULL,
    customer_id INT UNSIGNED NULL,
    table_name VARCHAR(64) NOT NULL,
    row_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(10) NOT NULL,
    before_json LONGTEXT NULL,
    after_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    undone_at DATETIME NULL,
    undo_note VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_translogica_import_log_run (run_id, id),
    KEY idx_translogica_import_log_row (table_name, row_id),
    CONSTRAINT fk_translogica_import_log_run FOREIGN KEY (run_id) REFERENCES translogica_import_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_row_decisions (
    tenant_id INT UNSIGNED NOT NULL,
    tl_customer_no VARCHAR(40) NOT NULL,
    decision VARCHAR(20) NOT NULL,
    customer_id INT UNSIGNED NULL,
    note VARCHAR(500) NULL,
    decided_by INT UNSIGNED NULL,
    decided_at DATETIME NOT NULL,
    PRIMARY KEY (tenant_id, tl_customer_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION lock_wait_timeout=@wc_tl_import_lock_wait;
