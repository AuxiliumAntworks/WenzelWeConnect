-- Staged operational schema only. No ownership backfill, grants or activation.
-- Selected DDL from local fixtures; see sources.json and README.md.

-- Source: tools/local-test/tenant-workspace.sql

CREATE TABLE tenant_workspace_releases (
    tenant_id INT UNSIGNED PRIMARY KEY,
    is_ready TINYINT(1) NOT NULL DEFAULT 0 CHECK (is_ready IN (0,1)),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Source: tools/local-test/tenant-offer-scopes.sql

CREATE TABLE tenant_offer_assignments (
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,offer_id,user_id),
 FOREIGN KEY (tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_offer_creators (
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,offer_id),
 FOREIGN KEY (tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-customer-relations.sql

CREATE TABLE tenant_internal_contacts (
 tenant_id INT UNSIGNED NOT NULL,
 contact_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,contact_id),
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 FOREIGN KEY(contact_id) REFERENCES wenzel_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Source: tools/local-test/tenant-offer-resources.sql

CREATE TABLE tenant_offer_resources (
 resource_kind VARCHAR(40) NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 owner_tenant_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(resource_kind,resource_id),
 CONSTRAINT fk_offer_resource_owner FOREIGN KEY(owner_tenant_id) REFERENCES app_tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_offer_resource_grants (
 resource_kind VARCHAR(40) NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(resource_kind,resource_id,tenant_id),
 CONSTRAINT fk_offer_resource_grant_resource FOREIGN KEY(resource_kind,resource_id) REFERENCES tenant_offer_resources(resource_kind,resource_id),
 CONSTRAINT fk_offer_resource_grant_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_offer_resource_grant_actor FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_offer_workflow_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 action_code VARCHAR(60) NOT NULL,
 request_key CHAR(32) NOT NULL,
 before_values LONGTEXT NULL,
 after_values LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_offer_workflow_request(tenant_id,request_key),
 CONSTRAINT fk_offer_workflow_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_offer_workflow_offer FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-status.sql

ALTER TABLE offers ADD tenant_status_revision INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE tenant_offer_status_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 old_status VARCHAR(100) NOT NULL,
 new_status VARCHAR(100) NOT NULL,
 revision INT UNSIGNED NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 INDEX(tenant_id,offer_id,id),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Source: tools/local-test/tenant-operation-settings.sql

CREATE TABLE tenant_operation_primary (
    id TINYINT UNSIGNED PRIMARY KEY CHECK(id=1),
    tenant_id INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_operation_permissions (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    area ENUM('mail','numbering') NOT NULL,
    can_write TINYINT NOT NULL DEFAULT 0 CHECK(can_write IN (0,1)),
    PRIMARY KEY(user_id,tenant_id,area),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_mail_settings (
    tenant_id INT UNSIGNED PRIMARY KEY,
    values_json JSON NOT NULL,
    smtp_password_encrypted TEXT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_mail_m365_connections (
    tenant_id INT UNSIGNED PRIMARY KEY,
    client_secret_encrypted TEXT NULL,
    access_token_encrypted MEDIUMTEXT NULL,
    refresh_token_encrypted MEDIUMTEXT NULL,
    token_expires_at BIGINT UNSIGNED NULL,
    connected_email VARCHAR(190) NULL,
    granted_scopes VARCHAR(1000) NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    connected_at DATETIME(6) NULL,
    updated_at DATETIME(6) NULL,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_number_ranges (
    tenant_id INT UNSIGNED NOT NULL,
    kind ENUM('offers','customers','cooperations') NOT NULL,
    prefix VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    format VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    next_value BIGINT UNSIGNED NOT NULL DEFAULT 1 CHECK(next_value>0),
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY(tenant_id,kind),
    UNIQUE(kind,prefix),
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_number_reservations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    kind ENUM('offers','customers','cooperations') NOT NULL,
    number VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reserved_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE(kind,number),
    FOREIGN KEY(tenant_id,kind) REFERENCES tenant_number_ranges(tenant_id,kind) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE tenant_operation_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    area ENUM('mail','numbering') NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NOT NULL,
    after_values JSON NOT NULL,
    reason VARCHAR(190) NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX(tenant_id,area,id),
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
