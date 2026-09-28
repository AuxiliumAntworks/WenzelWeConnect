CREATE TABLE tenant_tender_deliveries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 approval_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 package_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status VARCHAR(10) NOT NULL CHECK(status IN ('sending','sent','uncertain','failed')),
 recipient_contact_id INT UNSIGNED NOT NULL,
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 submission_id BIGINT UNSIGNED NULL,
 reconciled_by INT UNSIGNED NULL,
 reconciliation VARCHAR(16) NULL CHECK(reconciliation IS NULL OR reconciliation IN ('confirmed_sent','confirmed_failed')),
 reconciliation_reason VARCHAR(1000) NULL,
 reconciliation_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 reconciliation_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 completed_at DATETIME(6) NULL,
 reconciled_at DATETIME(6) NULL,
 UNIQUE KEY(tenant_id,actor_id,request_key),
 UNIQUE KEY(tenant_id,reconciled_by,reconciliation_request_key),
 KEY idx_tender_delivery_parent(tenant_id,tender_id,status),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(approval_id) REFERENCES tenant_tender_approvals(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT,
 FOREIGN KEY(submission_id) REFERENCES tenant_tender_submissions(id) ON DELETE RESTRICT,
 FOREIGN KEY(reconciled_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.delivery',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.delivery');
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.delivery.reconcile',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.delivery.reconcile');
