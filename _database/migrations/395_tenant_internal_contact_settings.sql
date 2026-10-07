-- Additive storage only. No contact reassignment and no runtime activation.
CREATE TABLE IF NOT EXISTS tenant_contact_settings (
    contact_id INT UNSIGNED NOT NULL PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    signature_text LONGTEXT NULL,
    UNIQUE KEY uq_tenant_contact_settings (tenant_id,contact_id),
    CONSTRAINT fk_tenant_contact_settings_contact FOREIGN KEY (tenant_id,contact_id)
        REFERENCES tenant_internal_contacts(tenant_id,contact_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_department_contact_settings (
    tenant_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    order_mail_contact_id INT UNSIGNED NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,department_id),
    CONSTRAINT fk_tenant_department_contacts_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id),
    CONSTRAINT fk_tenant_department_contacts_department FOREIGN KEY (department_id) REFERENCES wenzel_contact_departments(id),
    CONSTRAINT fk_tenant_department_contacts_mail FOREIGN KEY (tenant_id,order_mail_contact_id)
        REFERENCES tenant_contact_settings(tenant_id,contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_department_contact_leads (
    tenant_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id,department_id,contact_id),
    CONSTRAINT fk_tenant_department_contact_leads_settings FOREIGN KEY (tenant_id,department_id)
        REFERENCES tenant_department_contact_settings(tenant_id,department_id),
    CONSTRAINT fk_tenant_department_contact_leads_contact FOREIGN KEY (tenant_id,contact_id)
        REFERENCES tenant_contact_settings(tenant_id,contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_contact_settings_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    action_code VARCHAR(80) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    before_values LONGTEXT NULL,
    after_values LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tenant_contact_audit (tenant_id,id),
    CONSTRAINT fk_tenant_contact_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id),
    CONSTRAINT fk_tenant_contact_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Activation is committed with the final baseline adoption, never by a file upload.
CREATE TABLE IF NOT EXISTS tenant_contact_rollout (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 enabled TINYINT NOT NULL DEFAULT 0,
 activated_at DATETIME NULL,
 activated_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO tenant_contact_rollout(id,enabled) VALUES(1,0);
