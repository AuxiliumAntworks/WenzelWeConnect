-- Independent factory defaults; preserve historical global values only for Wenzel.
CREATE TABLE IF NOT EXISTS tenant_customer_defaults (
    tenant_id INT UNSIGNED PRIMARY KEY,
    payment_terms_days SMALLINT UNSIGNED NOT NULL DEFAULT 30 CHECK (payment_terms_days <= 3650),
    invoice_cycle_days SMALLINT UNSIGNED NOT NULL DEFAULT 30 CHECK (invoice_cycle_days <= 3650),
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS tenant_customer_defaults_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NOT NULL,
    after_values JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX (tenant_id,id),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- The previous global defaults belong to the historical Wenzel installation only.
-- Preserve an already configured tenant row on repeated execution.
INSERT IGNORE INTO tenant_customer_defaults (tenant_id,payment_terms_days,invoice_cycle_days)
SELECT t.id,
    COALESCE((SELECT LEAST(CAST(setting_value AS UNSIGNED),3650) FROM offer_settings WHERE setting_key='customer_default_payment_terms_days' AND is_active=1 AND setting_value REGEXP '^[0-9]+$' LIMIT 1),30),
    COALESCE((SELECT LEAST(CAST(setting_value AS UNSIGNED),3650) FROM offer_settings WHERE setting_key='customer_default_invoice_cycle_days' AND is_active=1 AND setting_value REGEXP '^[0-9]+$' LIMIT 1),30)
FROM app_tenants t WHERE t.code='wenzel';
