-- NULL preserves existing templates and historical snapshot fingerprints.
SET @company_section_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates ADD COLUMN IF NOT EXISTS pdf_company_section_enabled TINYINT NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
-- Only the requested Wenzel daily template; explicit choices survive repetition.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_company_section_enabled=0, t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily' AND t.pdf_company_section_enabled IS NULL;
SET SESSION lock_wait_timeout = @company_section_lock_wait;
