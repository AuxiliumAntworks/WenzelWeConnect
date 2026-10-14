-- Nullable presentation setting: old code/forms and all other templates keep their behavior.
SET @pdf_contact_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_contact_blocks_mode VARCHAR(10) NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
-- Seed only Wenzel-owned daily templates without an explicit decision. Repeat-safe.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_contact_blocks_mode='hide', t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily' AND t.pdf_contact_blocks_mode IS NULL;
SET SESSION lock_wait_timeout = @pdf_contact_lock_wait;
