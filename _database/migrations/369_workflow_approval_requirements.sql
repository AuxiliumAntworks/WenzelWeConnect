-- Additive policy configuration. NULL inherits; no existing approvals are changed.
ALTER TABLE roles ADD COLUMN IF NOT EXISTS offer_approval_required TINYINT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS tender_approval_required TINYINT UNSIGNED NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS offer_approval_required TINYINT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS tender_approval_required TINYINT UNSIGNED NULL;
ALTER TABLE tenant_roles ADD COLUMN IF NOT EXISTS offer_approval_required TINYINT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS tender_approval_required TINYINT UNSIGNED NULL;
CREATE TABLE IF NOT EXISTS workflow_approval_policy_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_id INT UNSIGNED NOT NULL,
 subject_type VARCHAR(20) NOT NULL,
 subject_id INT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NULL,
 module_code VARCHAR(10) NOT NULL,
 before_value TINYINT UNSIGNED NULL,
 after_value TINYINT UNSIGNED NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE roles SET offer_approval_required=0, tender_approval_required=0
 WHERE code='sales_internal' AND offer_approval_required IS NULL AND tender_approval_required IS NULL
 AND NOT EXISTS(SELECT 1 FROM workflow_approval_policy_audit a WHERE a.subject_type='role' AND a.subject_id=roles.id);
UPDATE tenant_roles SET offer_approval_required=0, tender_approval_required=0
 WHERE code='sales_internal' AND offer_approval_required IS NULL AND tender_approval_required IS NULL
 AND NOT EXISTS(SELECT 1 FROM workflow_approval_policy_audit a WHERE a.subject_type='tenant_role' AND a.subject_id=tenant_roles.id AND a.tenant_id=tenant_roles.tenant_id);
