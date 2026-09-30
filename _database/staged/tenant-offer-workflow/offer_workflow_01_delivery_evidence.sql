-- STAGED ONLY: delivery evidence schema. Does not activate tenant workflows.
-- Preconditions and rollout boundaries: README.md in this directory.
-- Historical approvals and archive documents are deliberately not imported.

-- Source: tools/local-test/tenant-offer-delivery.sql
CREATE TABLE tenant_offer_approval_documents (
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 document_id INT UNSIGNED NOT NULL,
 business_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 requested_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,offer_id),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_deliveries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 document_id INT UNSIGNED NOT NULL,
 status ENUM('sending','sent','uncertain') NOT NULL,
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 completed_at DATETIME NULL,
 UNIQUE KEY(tenant_id,request_key),
 KEY(tenant_id,offer_id,status),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-delivery-reconciliation.sql
ALTER TABLE tenant_offer_deliveries
 MODIFY status ENUM('sending','sent','uncertain','failed') NOT NULL,
 ADD reconciled_by INT UNSIGNED NULL AFTER completed_at,
 ADD reconciliation ENUM('confirmed_sent','confirmed_failed') NULL AFTER reconciled_by,
 ADD reconciliation_reason VARCHAR(1000) NULL AFTER reconciliation,
 ADD reconciliation_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER reconciliation_reason,
 ADD reconciliation_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER reconciliation_request_key,
 ADD reconciled_at DATETIME(6) NULL AFTER reconciliation_payload_hash,
 ADD UNIQUE KEY uq_tenant_offer_delivery_reconciliation(tenant_id,reconciled_by,reconciliation_request_key),
 ADD CONSTRAINT fk_tenant_offer_delivery_reconciled_by FOREIGN KEY(reconciled_by) REFERENCES users(id) ON DELETE RESTRICT;

INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'offers.delivery.reconcile',1 FROM app_tenants
 WHERE NOT EXISTS(
  SELECT 1 FROM tenant_permission_scopes s
  WHERE s.tenant_id=app_tenants.id AND s.scope_code='offers.delivery.reconcile'
 );

-- Source: tools/local-test/tenant-offer-customer-links.sql
CREATE TABLE tenant_offer_customer_links (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 document_id INT UNSIGNED NOT NULL,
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
 document_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 business_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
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
 KEY idx_offer_customer_link_parent(tenant_id,offer_id,expires_at),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT,
 FOREIGN KEY(revoked_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_offer_customer_link_accesses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 link_id BIGINT UNSIGNED NOT NULL,
 event_code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL CHECK(event_code IN ('page','download')),
 client_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 KEY idx_offer_customer_link_access(link_id,occurred_at),
 FOREIGN KEY(link_id) REFERENCES tenant_offer_customer_links(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-customer-link-deliveries.sql
CREATE TABLE tenant_offer_customer_link_deliveries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 link_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 document_id INT UNSIGNED NOT NULL,
 document_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('sending','sent','uncertain','failed') NOT NULL,
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 completed_at DATETIME(6) NULL,
 reconciled_by INT UNSIGNED NULL,
 reconciliation ENUM('confirmed_sent','confirmed_failed') NULL,
 reconciliation_reason VARCHAR(1000) NULL,
 reconciliation_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 reconciliation_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 reconciled_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(tenant_id,actor_id,request_key),
 UNIQUE KEY(link_id),
 UNIQUE KEY(tenant_id,reconciled_by,reconciliation_request_key),
 KEY idx_offer_customer_link_delivery_parent(tenant_id,offer_id,status),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(link_id) REFERENCES tenant_offer_customer_links(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT,
 FOREIGN KEY(reconciled_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-internal-deliveries.sql
CREATE TABLE tenant_offer_internal_deliveries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 recipient_user_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 document_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('sending','sent','uncertain','failed') NOT NULL,
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 completed_at DATETIME(6) NULL,
 reconciled_by INT UNSIGNED NULL,
 reconciliation ENUM('confirmed_sent','confirmed_failed') NULL,
 reconciliation_reason VARCHAR(1000) NULL,
 reconciliation_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 reconciliation_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 reconciled_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_offer_internal_delivery_request(tenant_id,actor_id,request_key),
 UNIQUE KEY uq_offer_internal_delivery_reconciliation(tenant_id,reconciled_by,reconciliation_request_key),
 KEY idx_offer_internal_delivery_parent(tenant_id,offer_id,recipient_user_id,status),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY(recipient_user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY(reconciled_by,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-approval-notifications.sql
CREATE TABLE tenant_offer_approval_notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 recipient_user_id INT UNSIGNED NOT NULL,
 workflow_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_type ENUM('requested','granted') NOT NULL,
 status ENUM('pending','sending','sent','uncertain','failed','skipped','blocked') NOT NULL DEFAULT 'pending',
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 body_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 error_message VARCHAR(1000) NULL,
 started_at DATETIME(6) NULL,
 completed_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_offer_approval_notification(tenant_id,workflow_request_key,event_type,recipient_user_id),
 KEY idx_offer_approval_notification_status(tenant_id,status,created_at),
 KEY idx_offer_approval_notification_offer(tenant_id,offer_id,id),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY(recipient_user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Source: tools/local-test/tenant-offer-sent-followups.sql
ALTER TABLE tenant_offer_deliveries
 ADD UNIQUE KEY uq_tenant_offer_delivery_id(tenant_id,id);

CREATE TABLE tenant_offer_sent_notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 delivery_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 recipient_user_id INT UNSIGNED NOT NULL,
 status ENUM('pending','sending','sent','uncertain','failed','skipped','blocked') NOT NULL DEFAULT 'pending',
 recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 body_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 error_message VARCHAR(1000) NULL,
 started_at DATETIME(6) NULL,
 completed_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_offer_sent_notification(tenant_id,delivery_id,recipient_user_id),
 KEY idx_offer_sent_notification_queue(status,created_at,id),
 KEY idx_offer_sent_notification_offer(tenant_id,offer_id,id),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(tenant_id,delivery_id) REFERENCES tenant_offer_deliveries(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY(recipient_user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
