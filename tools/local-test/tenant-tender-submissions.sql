CREATE TABLE tenant_tender_submissions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 approval_id BIGINT UNSIGNED NOT NULL,
 submitted_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 channel VARCHAR(10) NOT NULL CHECK(channel IN ('portal','email','other')),
 destination VARCHAR(500) NOT NULL,
 external_reference VARCHAR(500) NOT NULL,
 note TEXT NULL,
 submitted_at DATETIME NOT NULL,
 recorded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 package_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 UNIQUE KEY(tenant_id,tender_id),
 UNIQUE KEY(approval_id),
 UNIQUE KEY(tenant_id,submitted_by,request_key),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(approval_id) REFERENCES tenant_tender_approvals(id) ON DELETE RESTRICT,
 FOREIGN KEY(submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.submission',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.submission');
