-- Additive storage for contact-based notices. No import, activation or change to historic user outboxes.
CREATE TABLE IF NOT EXISTS tenant_offer_sales_notice_batches (
 delivery_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 parent_message_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 plan_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 plan_json LONGTEXT NOT NULL,
 progress_json LONGTEXT NOT NULL,
 status ENUM('pending','complete','review') NOT NULL DEFAULT 'pending',
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 KEY idx_offer_sales_notice_pending(status,delivery_id),
 KEY idx_offer_sales_notice_offer(tenant_id,offer_id,delivery_id),
 CONSTRAINT fk_offer_sales_notice_delivery FOREIGN KEY(tenant_id,delivery_id) REFERENCES tenant_offer_deliveries(tenant_id,id) ON DELETE RESTRICT,
 CONSTRAINT fk_offer_sales_notice_offer FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 CONSTRAINT fk_offer_sales_notice_actor FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
