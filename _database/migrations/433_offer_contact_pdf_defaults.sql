-- Additive defaults only: existing offers and historical PDFs remain unchanged.
SET @contact_defaults_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates ADD COLUMN IF NOT EXISTS pdf_contact_defaults_json LONGTEXT NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_contact_defaults_json='{"processor":1,"sales":0,"dispatcher":0,"area_lead":0,"dispatcher_mail":0,"cover_roles":1}',
    t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily' AND t.pdf_contact_defaults_json IS NULL;
SET SESSION lock_wait_timeout = @contact_defaults_lock_wait;
