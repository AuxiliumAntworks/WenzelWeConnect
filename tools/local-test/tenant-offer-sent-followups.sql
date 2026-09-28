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
