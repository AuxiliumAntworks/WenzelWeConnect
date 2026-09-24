CREATE TABLE IF NOT EXISTS customer_default_base (
    id TINYINT UNSIGNED PRIMARY KEY CHECK (id=1),
    payment_terms_days SMALLINT UNSIGNED NOT NULL DEFAULT 30 CHECK (payment_terms_days<=3650),
    invoice_cycle_days SMALLINT UNSIGNED NOT NULL DEFAULT 30 CHECK (invoice_cycle_days<=3650),
    revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;
-- Start the shared base with Wenzel's current values; never overwrite an existing base.
INSERT IGNORE INTO customer_default_base(id,payment_terms_days,invoice_cycle_days)
SELECT 1,d.payment_terms_days,d.invoice_cycle_days
FROM tenant_customer_defaults d JOIN app_tenants t ON t.id=d.tenant_id
WHERE t.code='wenzel';
INSERT IGNORE INTO customer_default_base(id) VALUES(1);
ALTER TABLE tenant_customer_defaults ADD COLUMN IF NOT EXISTS use_base TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (use_base IN (0,1));
CREATE TABLE IF NOT EXISTS customer_default_base_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NOT NULL,
    after_values JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
