-- Explicit mailbox ownership. Existing bindings remain unchanged until reviewed.
CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_mailbox_owners (
    mailbox_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    provider_tenant_id VARCHAR(100) NOT NULL,
    primary_calendar_id VARCHAR(1024) NOT NULL,
    mailbox_address VARCHAR(190) NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_mailbox_contexts (
    binding_id BIGINT UNSIGNED PRIMARY KEY,
    mailbox_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mailbox_id BIGINT UNSIGNED NOT NULL,
    source_address VARCHAR(190) NOT NULL,
    graph_user VARCHAR(190) NOT NULL,
    KEY idx_lead_mailbox_context (mailbox_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_calendar_provision (
    mailbox_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_kind VARCHAR(20) NOT NULL,
    calendar_name VARCHAR(255) NOT NULL,
    calendar_id VARCHAR(1024) NULL,
    started_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (mailbox_key,source_kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
