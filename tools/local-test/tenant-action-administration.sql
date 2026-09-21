-- Local effective-action administration audit; never a production activation.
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
