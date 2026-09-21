CREATE TABLE tenant_operation_primary (
    id TINYINT UNSIGNED PRIMARY KEY CHECK(id=1),
    tenant_id INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE tenant_operation_permissions (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    area ENUM('mail','numbering') NOT NULL,
    can_write TINYINT NOT NULL DEFAULT 0 CHECK(can_write IN (0,1)),
    PRIMARY KEY(user_id,tenant_id,area),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE tenant_mail_settings (
    tenant_id INT UNSIGNED PRIMARY KEY,
    values_json JSON NOT NULL,
    smtp_password_encrypted TEXT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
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
) ENGINE=InnoDB;
CREATE TABLE tenant_number_reservations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    kind ENUM('offers','customers','cooperations') NOT NULL,
    number VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reserved_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE(kind,number),
    FOREIGN KEY(tenant_id,kind) REFERENCES tenant_number_ranges(tenant_id,kind) ON DELETE RESTRICT
) ENGINE=InnoDB;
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
) ENGINE=InnoDB;
