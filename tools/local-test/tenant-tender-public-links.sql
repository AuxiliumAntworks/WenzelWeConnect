CREATE TABLE tenant_tender_public_links (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 approval_id BIGINT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 recipient_contact_id INT UNSIGNED NOT NULL,
 recipient_name VARCHAR(255) NOT NULL,
 recipient_email VARCHAR(254) NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 storage_path VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 file_name VARCHAR(255) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 package_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at DATETIME(6) NOT NULL,
 revoked_by INT UNSIGNED NULL,
 revoke_reason VARCHAR(1000) NULL,
 revoke_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 revoke_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 revoked_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(token_hash),
 UNIQUE KEY(storage_path),
 UNIQUE KEY(tenant_id,created_by,request_key),
 UNIQUE KEY(tenant_id,revoked_by,revoke_request_key),
 KEY idx_tender_public_link_parent(tenant_id,tender_id,expires_at),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(approval_id) REFERENCES tenant_tender_approvals(id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT,
 FOREIGN KEY(revoked_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_tender_public_link_accesses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 link_id BIGINT UNSIGNED NOT NULL,
 event_code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL CHECK(event_code IN ('page','download')),
 client_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 KEY idx_tender_public_link_access(link_id,occurred_at),
 FOREIGN KEY(link_id) REFERENCES tenant_tender_public_links(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.public_link',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.public_link');
