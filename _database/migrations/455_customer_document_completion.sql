-- Additive deployment prerequisites. Existing documents, tokens, versions and messages remain unchanged.
CREATE TABLE IF NOT EXISTS tenant_document_operations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) NOT NULL,
 action_code VARCHAR(40) NOT NULL,
 payload_sha256 CHAR(64) NOT NULL,
 document_id BIGINT UNSIGNED NULL,
 result_json LONGTEXT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_document_operation(tenant_id,actor_id,request_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_document_deliveries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 document_id BIGINT UNSIGNED NOT NULL,
 operation_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 action_code VARCHAR(40) NOT NULL,
 recipient_user_id BIGINT UNSIGNED NULL,
 recipient VARCHAR(254) NOT NULL,
 subject TEXT NOT NULL,
 body LONGTEXT NOT NULL,
 payload_sha256 CHAR(64) NOT NULL,
 document_sha256 CHAR(64) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 reason VARCHAR(80) NULL,
 claimed_by BIGINT UNSIGNED NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 started_at DATETIME(6) NULL,
 completed_at DATETIME(6) NULL,
 KEY idx_document_delivery_scope(tenant_id,document_id,operation_id,id),
 KEY idx_document_delivery_status(status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_document_delivery_resolutions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 document_id BIGINT UNSIGNED NOT NULL,
 delivery_kind VARCHAR(20) NOT NULL,
 delivery_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) NOT NULL,
 resolution VARCHAR(30) NOT NULL,
 proof VARCHAR(1000) NOT NULL,
 reason TEXT NOT NULL,
 payload_sha256 CHAR(64) NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_document_delivery_resolution(delivery_kind,delivery_id),
 UNIQUE KEY uq_document_resolution_request(tenant_id,actor_id,request_key),
 KEY idx_document_resolution_scope(tenant_id,document_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Explicit compatibility binding, prepared by the rollout tool before activation; never inferred from a POST.
CREATE TABLE IF NOT EXISTS tenant_document_legacy_binding (
 id TINYINT UNSIGNED PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 prepared_by BIGINT UNSIGNED NOT NULL,
 prepared_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 is_active TINYINT NOT NULL DEFAULT 0,
 is_enabled TINYINT NOT NULL DEFAULT 0,
 activated_at DATETIME(6) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_document_legacy_versions (
 document_id BIGINT UNSIGNED PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 expected_sha256 CHAR(64) NOT NULL,
 captured_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- No user content. Connection-owned named locks distinguish active requests from crashed workers.
CREATE TABLE IF NOT EXISTS tenant_document_request_leases (
 request_key CHAR(32) PRIMARY KEY,
 started_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
