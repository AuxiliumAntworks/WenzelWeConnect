-- Correction to 413: the choice is a PDF template, never a block preset.
-- Retain every historical offer and all previously materialized block instances.
SET @pdf_template_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_layout_key VARCHAR(20) NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_offer_pdf_layout_key (pdf_layout_key),
    ALGORITHM=INPLACE, LOCK=NONE;
CREATE TABLE IF NOT EXISTS offer_pdf_template_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    previous_template_id INT UNSIGNED NULL,
    template_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_pdf_template_event_offer (offer_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- All profile/resource data is committed together; a failed connection rolls back this unit.
START TRANSACTION;
SET @pdf_template_base = (SELECT id FROM offer_templates WHERE pdf_layout_key IS NULL ORDER BY is_default DESC,id LIMIT 1);
SET @pdf_template_base_sql = IF(@pdf_template_base IS NOT NULL, 'DO 0', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Existing PDF template baseline missing; migration stopped'");
PREPARE pdf_template_base_check FROM @pdf_template_base_sql;
EXECUTE pdf_template_base_check;
DEALLOCATE PREPARE pdf_template_base_check;
SET @pdf_template_annual_new = NOT EXISTS(SELECT 1 FROM offer_templates WHERE pdf_layout_key='annual');
SET @pdf_template_daily_new = NOT EXISTS(SELECT 1 FROM offer_templates WHERE pdf_layout_key='daily');
INSERT INTO offer_templates(name,description,template_type,intro_text,footer_text,terms_text,is_default,is_active,created_at,updated_at,pdf_layout_key)
SELECT 'Jahresofferte','PDF-Vorlage; bisherige Bausteinlayouts als Ausgangsstand.',template_type,intro_text,footer_text,terms_text,0,1,NOW(),NOW(),'annual'
FROM offer_templates WHERE id=@pdf_template_base AND NOT EXISTS(SELECT 1 FROM offer_templates WHERE pdf_layout_key='annual');
INSERT INTO offer_templates(name,description,template_type,intro_text,footer_text,terms_text,is_default,is_active,created_at,updated_at,pdf_layout_key)
SELECT 'Tagespreisofferte','PDF-Vorlage; bisherige Bausteinlayouts als Ausgangsstand.',template_type,intro_text,footer_text,terms_text,0,1,NOW(),NOW(),'daily'
FROM offer_templates WHERE id=@pdf_template_base AND NOT EXISTS(SELECT 1 FROM offer_templates WHERE pdf_layout_key='daily');
-- Copy only the existing document-template resource boundary, never blanket grants.
SET @pdf_template_resource_sql = IF(EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_offer_resources'),
 'INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT ''template'',t.id,r.owner_tenant_id FROM offer_templates t JOIN tenant_offer_resources r ON r.resource_kind=''template'' AND r.resource_id=@pdf_template_base WHERE (t.pdf_layout_key=''annual'' AND @pdf_template_annual_new=1) OR (t.pdf_layout_key=''daily'' AND @pdf_template_daily_new=1)', 'DO 0');
PREPARE pdf_template_resources FROM @pdf_template_resource_sql;
EXECUTE pdf_template_resources;
DEALLOCATE PREPARE pdf_template_resources;
SET @pdf_template_grant_sql = IF(EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_offer_resource_grants'),
 'INSERT IGNORE INTO tenant_offer_resource_grants(resource_kind,resource_id,tenant_id,created_by,created_at) SELECT ''template'',t.id,g.tenant_id,g.created_by,g.created_at FROM offer_templates t JOIN tenant_offer_resource_grants g ON g.resource_kind=''template'' AND g.resource_id=@pdf_template_base WHERE (t.pdf_layout_key=''annual'' AND @pdf_template_annual_new=1) OR (t.pdf_layout_key=''daily'' AND @pdf_template_daily_new=1)', 'DO 0');
PREPARE pdf_template_grants FROM @pdf_template_grant_sql;
EXECUTE pdf_template_grants;
DEALLOCATE PREPARE pdf_template_grants;
-- Hide only untouched, unused accidental presets from 413. Configured/used sets remain intact.
UPDATE offer_block_template_sets t SET t.is_active=0
WHERE ((t.code='offer_creation_annual' AND t.creation_kind='annual') OR (t.code='offer_creation_daily' AND t.creation_kind='daily'))
AND t.service_groups_json IS NULL
AND NOT EXISTS(SELECT 1 FROM offer_block_template_items i WHERE i.template_id=t.id)
AND NOT EXISTS(SELECT 1 FROM offers o WHERE o.creation_template_id=t.id);
COMMIT;
SET SESSION lock_wait_timeout = @pdf_template_lock_wait;
