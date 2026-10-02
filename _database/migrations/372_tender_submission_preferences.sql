-- Additive, repeatable; no backfill or changes to historic tender/approval content.
CREATE TABLE IF NOT EXISTS tenant_tender_submission_preferences (
    tenant_id BIGINT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    submission_type VARCHAR(16) NOT NULL,
    submission_email VARCHAR(254) NOT NULL DEFAULT '',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (tenant_id,tender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
