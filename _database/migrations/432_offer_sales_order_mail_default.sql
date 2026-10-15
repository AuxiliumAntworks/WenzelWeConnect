-- Additive and repeat-safe; no offer, contact assignment or historical PDF is changed.
SET @sales_mail_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_sales_order_mail_default TINYINT(1) NULL,
    ADD COLUMN IF NOT EXISTS pdf_sales_order_mail_position VARCHAR(10) NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_sales_order_mail_default=CASE WHEN t.pdf_layout_key='daily' THEN 1 ELSE 0 END,
    t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key IN ('daily','annual') AND t.pdf_sales_order_mail_default IS NULL;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_sales_order_mail_position=CASE WHEN t.pdf_layout_key='daily' THEN 'cover' ELSE 'booking' END,
    t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key IN ('daily','annual') AND t.pdf_sales_order_mail_position IS NULL;
SET SESSION lock_wait_timeout = @sales_mail_lock_wait;
