-- Stapelverarbeitung für große Excel-Abgleiche ohne lange HTTP-Anfragen.

CREATE TABLE IF NOT EXISTS customer_reconciliation_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'queued',
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    processed_rows INT UNSIGNED NOT NULL DEFAULT 0,
    last_source_row INT UNSIGNED NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_reconciliation_job_import (import_id),
    KEY idx_customer_reconciliation_jobs_status (status, updated_at),
    CONSTRAINT fk_customer_reconciliation_jobs_import FOREIGN KEY (import_id) REFERENCES customer_reconciliation_imports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
