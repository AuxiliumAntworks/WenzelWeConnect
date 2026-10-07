-- Preserve immutable ASCII source hashes while accepting full Unicode calendar names
-- and audit snapshots on installations whose database default is still utf8mb3.
-- No source assignment, historical adoption or workflow activation.
SET SESSION lock_wait_timeout=5;
ALTER TABLE tenant_lead_microsoft_sources DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE tenant_lead_microsoft_bindings
    DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
    MODIFY provider_tenant_id VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY provider_user_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY source_kind VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY source_id VARCHAR(1024) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY source_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;
ALTER TABLE tenant_lead_microsoft_defaults
    DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
    MODIFY source_kind VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;
ALTER TABLE tenant_lead_microsoft_audit
    DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
    MODIFY before_values LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    MODIFY after_values LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;
