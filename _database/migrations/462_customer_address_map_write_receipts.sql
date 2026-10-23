-- Additive durable replay receipts; no ownership, grant or activation change.
SET @wc_map_receipt_previous_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
CREATE TABLE IF NOT EXISTS tenant_address_map_write_receipts (
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    action_code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    map_id BIGINT UNSIGNED NOT NULL,
    payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    result_json TEXT NOT NULL,
    cleanup_json TEXT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (tenant_id,actor_id,request_key),
    KEY idx_map_receipt (tenant_id,map_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET SESSION lock_wait_timeout=@wc_map_receipt_previous_lock_wait;
