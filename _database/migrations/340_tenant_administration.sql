-- Tenant administration only. No automatic user grants or operative data backfill.

CREATE TABLE app_tenants (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(190) NOT NULL,
    access_enabled TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_app_tenants_code (code),
    CONSTRAINT chk_app_tenants_enabled CHECK (access_enabled IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_tenant_memberships (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    status ENUM('active','disabled') NOT NULL DEFAULT 'disabled',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id,tenant_id),
    KEY idx_membership_tenant (tenant_id,user_id),
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_membership_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_tenants (code,name) VALUES
('wenzel','Wenzel Logistics GmbH'),
('globalmind','GlobalMind'),
('wecombi','WeCombi');

CREATE TABLE tenant_permission_scopes (
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,scope_code),
    CONSTRAINT chk_tenant_scope_enabled CHECK (is_enabled IN (0,1)),
    CONSTRAINT fk_tenant_scope_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(190) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tenant_role_identity (tenant_id,id),
    UNIQUE KEY uq_tenant_role_code (tenant_id,code),
    CONSTRAINT fk_tenant_role_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_role_permissions (
    tenant_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    access_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,role_id,scope_code),
    CONSTRAINT chk_tenant_role_level CHECK (access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_permission_role FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_permission_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_user_roles (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,role_id),
    CONSTRAINT fk_tenant_user_role_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_user_role_role FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_user_permission_overrides (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    access_level TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,scope_code),
    CONSTRAINT chk_tenant_override_level CHECK (access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_override_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_override_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_permission_administrators (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    max_access_level TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,scope_code),
    CONSTRAINT chk_tenant_admin_max CHECK (max_access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_admin_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_admin_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_permission_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    change_type ENUM('user_override','role_default') NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    before_level TINYINT UNSIGNED NULL,
    after_level TINYINT UNSIGNED NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_tenant_audit (tenant_id,id),
    CONSTRAINT chk_tenant_audit_before CHECK (before_level IS NULL OR before_level BETWEEN 0 AND 3),
    CONSTRAINT chk_tenant_audit_after CHECK (after_level IS NULL OR after_level BETWEEN 0 AND 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_role_action_drafts (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 decisions LONGTEXT NOT NULL CHECK (JSON_VALID(decisions)),
 PRIMARY KEY (tenant_id,role_id),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_role_action_draft_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 before_decisions LONGTEXT NOT NULL CHECK (JSON_VALID(before_decisions)),
 after_decisions LONGTEXT NOT NULL CHECK (JSON_VALID(after_decisions)),
 occurred_at DATETIME(6) NOT NULL,
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_action_policies (
 tenant_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (is_enabled IN (0,1)),
 PRIMARY KEY (tenant_id,scope_code),
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_role_action_permissions (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action_code VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_allowed TINYINT UNSIGNED NOT NULL CHECK (is_allowed IN (0,1)),
 PRIMARY KEY (tenant_id,role_id,scope_code,action_code),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_action_policies(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_user_action_overrides (
 user_id INT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action_code VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_allowed TINYINT UNSIGNED NOT NULL CHECK (is_allowed IN (0,1)),
 PRIMARY KEY (user_id,tenant_id,scope_code,action_code),
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_action_policies(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_action_permission_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 subject_type ENUM('role','user') NOT NULL,
 subject_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_decisions JSON NOT NULL,
 after_decisions JSON NOT NULL,
 occurred_at DATETIME(6) NOT NULL,
 INDEX idx_action_audit_subject (tenant_id,subject_type,subject_id,id),
 FOREIGN KEY (tenant_id) REFERENCES app_tenants(id),
 FOREIGN KEY (actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_registry_administrators (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE app_tenants ADD revision INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE tenant_registry_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NULL,
    after_values JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX (tenant_id,id),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE user_tenant_memberships ADD revision INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE tenant_membership_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_values JSON NOT NULL,
 after_values JSON NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 INDEX (tenant_id,user_id,id),
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE app_tenants
 ADD entry_domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD UNIQUE KEY uq_app_tenants_entry_domain(entry_domain);
UPDATE app_tenants SET entry_domain='weconnect.wenzel-logistics.com' WHERE code='wenzel';
UPDATE app_tenants SET entry_domain='weconnect.global-mind.at' WHERE code='globalmind';

CREATE TABLE tenant_role_offer_scopes (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 scope_mode ENUM('own','all_read','all_write') NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY (tenant_id,role_id),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_offer_scope_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_mode VARCHAR(20) NOT NULL,
 after_mode VARCHAR(20) NOT NULL,
 revision INT UNSIGNED NOT NULL,
 occurred_at DATETIME(6) NOT NULL,
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
