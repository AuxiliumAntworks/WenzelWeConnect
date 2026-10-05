-- Additive, repeatable; existing tenders and their evidence are not rewritten.
CREATE TABLE IF NOT EXISTS tenant_tender_trash (
    tender_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    deleted_at DATETIME(6) NULL,
    deleted_by BIGINT UNSIGNED NULL,
    restored_at DATETIME(6) NULL,
    restored_by BIGINT UNSIGNED NULL,
    PRIMARY KEY (tender_id),
    KEY tenant_deleted (tenant_id,deleted_at,tender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
