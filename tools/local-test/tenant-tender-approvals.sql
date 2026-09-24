CREATE TABLE tenant_tender_approvals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 requested_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mode VARCHAR(3) NOT NULL CHECK(mode IN ('all','any')),
 status VARCHAR(10) NOT NULL CHECK(status IN ('pending','approved','rejected')),
 previous_status VARCHAR(40) NOT NULL,
 snapshot_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 document_manifest LONGTEXT NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 completed_at DATETIME(6) NULL,
 UNIQUE KEY(tenant_id,requested_by,request_key),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_tender_approval_decisions (
 approval_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected','not_required')),
 note TEXT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 decided_at DATETIME(6) NULL,
 PRIMARY KEY(approval_id,user_id),
 FOREIGN KEY(approval_id) REFERENCES tenant_tender_approvals(id) ON DELETE RESTRICT,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.approval',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.approval');
