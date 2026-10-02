-- Additive and repeatable. Does not change tender status, approval or submission records.
CREATE TABLE IF NOT EXISTS tenant_tender_overview_deliveries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    pdf_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recipient_ids_json TEXT NOT NULL,
    recipients TEXT NOT NULL,
    subject VARCHAR(255) NOT NULL,
    document_ids_json TEXT NOT NULL,
    status VARCHAR(16) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    completed_at DATETIME(6) NULL,
    resolved_by BIGINT UNSIGNED NULL,
    resolution_reason VARCHAR(1000) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY request_once (tenant_id,actor_id,request_key),
    KEY tender_history (tenant_id,tender_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
