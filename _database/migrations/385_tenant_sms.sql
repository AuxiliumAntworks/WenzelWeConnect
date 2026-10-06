-- Additive SMS schema; no grants, credentials, activation or existing-data updates.
CREATE TABLE IF NOT EXISTS tenant_sms_settings (
 tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
 enabled TINYINT NOT NULL DEFAULT 0,
 test_mode TINYINT NOT NULL DEFAULT 1,
 endpoint VARCHAR(100) NOT NULL DEFAULT 'https://api.linkmobility.eu',
 token_cipher TEXT NULL,
 sender VARCHAR(30) NOT NULL DEFAULT '',
 sender_type VARCHAR(20) NOT NULL DEFAULT 'alphanumeric',
 max_segments INT NOT NULL DEFAULT 3,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 updated_by INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sms_settings_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT chk_sms_settings CHECK(enabled IN(0,1) AND test_mode IN(0,1) AND max_segments BETWEEN 1 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_sms_permissions (
 tenant_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 can_send TINYINT NOT NULL DEFAULT 0,
 view_others TINYINT NOT NULL DEFAULT 0,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 updated_by INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,user_id),
 CONSTRAINT fk_sms_permission_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_sms_permission_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT chk_sms_permissions CHECK(can_send IN(0,1) AND view_others IN(0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_sms_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 contact_kind VARCHAR(20) NOT NULL,
 contact_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL DEFAULT 0,
 recipient_name VARCHAR(255) NOT NULL,
 recipient_mobile VARCHAR(80) NOT NULL,
 sender VARCHAR(30) NOT NULL,
 body TEXT NOT NULL,
 test_mode TINYINT NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'uncertain',
 provider_code INT NULL,
 transfer_id VARCHAR(190) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_sms_request(tenant_id,actor_id,request_id),
 KEY idx_sms_history(tenant_id,id),
 KEY idx_sms_own_history(tenant_id,actor_id,id),
 CONSTRAINT fk_sms_message_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_sms_message_actor FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_sms_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 action VARCHAR(30) NOT NULL,
 subject_id BIGINT UNSIGNED NOT NULL,
 details TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_sms_audit(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
