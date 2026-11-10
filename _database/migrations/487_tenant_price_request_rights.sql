-- Paket C-II-b2 (decisions W5–W7, 05.11.2026): tenant reference of price requests and separately granted price
-- request actions. Additive: new audit table, new nullable column with index (NULL = request of the previous path /
-- legacy owner, no backfill), role standards inserted only where no value exists yet (INSERT IGNORE). No existing
-- permission or request content is changed.
ALTER TABLE spot_price_requests ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER id;
ALTER TABLE spot_price_requests ADD INDEX IF NOT EXISTS idx_spot_price_requests_tenant (tenant_id, status_code);

CREATE TABLE IF NOT EXISTS tenant_price_request_action_permission_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    subject_type ENUM('role','user') NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_decisions JSON NOT NULL,
    after_decisions JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_price_request_action_audit_subject (tenant_id,subject_type,subject_id,id),
    CONSTRAINT fk_price_request_action_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_price_request_action_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- W7: role standards W5 for existing tenant roles with the standard role codes.
INSERT IGNORE INTO tenant_role_action_permissions (tenant_id,role_id,scope_code,action_code,is_allowed)
SELECT r.tenant_id, r.id, 'offers', standard.action_code, 1
FROM tenant_roles r
JOIN (
    SELECT 'admin' AS role_code, 'action.offers.price_requests.view' AS action_code
    UNION ALL SELECT 'admin', 'action.offers.price_requests.create'
    UNION ALL SELECT 'admin', 'action.offers.price_requests.respond'
    UNION ALL SELECT 'sales_internal', 'action.offers.price_requests.view'
    UNION ALL SELECT 'sales_internal', 'action.offers.price_requests.create'
    UNION ALL SELECT 'sales_external', 'action.offers.price_requests.view'
    UNION ALL SELECT 'sales_external', 'action.offers.price_requests.create'
    UNION ALL SELECT 'disponent', 'action.offers.price_requests.view'
    UNION ALL SELECT 'disponent', 'action.offers.price_requests.respond'
    UNION ALL SELECT 'viewer', 'action.offers.price_requests.view'
) standard ON standard.role_code = r.code
JOIN tenant_action_policies policy ON policy.tenant_id = r.tenant_id AND policy.scope_code = 'offers';
