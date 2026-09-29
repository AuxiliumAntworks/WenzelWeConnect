-- Offers are tenant-owned. Companies, contacts, addresses and their relations remain shared.

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER id;

UPDATE offers o
JOIN app_tenants t ON t.code='wenzel'
SET o.tenant_id=t.id
WHERE o.tenant_id IS NULL;

ALTER TABLE offers
    MODIFY tenant_id INT UNSIGNED NOT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_offers_tenant_identity (tenant_id,id);

ALTER TABLE offer_freight_matrices
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER id;

UPDATE offer_freight_matrices m
JOIN offers o ON o.id=m.offer_id
SET m.tenant_id=o.tenant_id
WHERE m.tenant_id IS NULL;

ALTER TABLE offer_freight_matrices
    MODIFY tenant_id INT UNSIGNED NOT NULL,
    MODIFY offer_id INT UNSIGNED NOT NULL,
    ADD INDEX IF NOT EXISTS idx_offer_freight_matrices_tenant_offer (tenant_id,offer_id);

SET @wc_schema = DATABASE();
SET @wc_fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=@wc_schema
      AND TABLE_NAME='offers'
      AND CONSTRAINT_NAME='fk_offers_tenant'
);
SET @wc_sql = IF(@wc_fk_exists=0,
    'ALTER TABLE offers ADD CONSTRAINT fk_offers_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT',
    'SET @wc_noop=1'
);
PREPARE wc_stmt FROM @wc_sql;
EXECUTE wc_stmt;
DEALLOCATE PREPARE wc_stmt;

SET @wc_fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=@wc_schema
      AND TABLE_NAME='offer_freight_matrices'
      AND CONSTRAINT_NAME='fk_offer_freight_matrices_tenant_offer'
);
SET @wc_sql = IF(@wc_fk_exists=0,
    'ALTER TABLE offer_freight_matrices ADD CONSTRAINT fk_offer_freight_matrices_tenant_offer FOREIGN KEY (tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT',
    'SET @wc_noop=1'
);
PREPARE wc_stmt FROM @wc_sql;
EXECUTE wc_stmt;
DEALLOCATE PREPARE wc_stmt;
