-- Additive audit only. No permission grants, role defaults or operating gates are changed.
CREATE TABLE IF NOT EXISTS tenant_document_action_permission_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    subject_type ENUM('role','user') NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_decisions JSON NOT NULL,
    after_decisions JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_doc_action_audit_subject (tenant_id,subject_type,subject_id,id),
    CONSTRAINT fk_doc_action_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_doc_action_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
